<?php
declare(strict_types=1);

namespace GouveaTech\Media\Tests;

use GouveaTech\Media\Exception\InvalidMediaException;
use GouveaTech\Media\Exception\MediaLimitException;
use GouveaTech\Media\Exception\MediaStorageException;
use GouveaTech\Media\ImageFormat;
use GouveaTech\Media\ImageProcessor;
use GouveaTech\Media\ImageTransform;
use GouveaTech\Media\MediaChoice;
use GouveaTech\Media\MediaLimits;
use GouveaTech\Media\MediaPicker;
use GouveaTech\Media\MediaUploadService;
use GouveaTech\Storage\Capabilities;
use GouveaTech\Storage\Exception\FileAlreadyExistsException;
use GouveaTech\Storage\Exception\StorageUnavailableException;
use GouveaTech\Storage\FileMetadata;
use GouveaTech\Storage\ListOptions;
use GouveaTech\Storage\ListPage;
use GouveaTech\Storage\Local\LocalStorage;
use GouveaTech\Storage\StorageInterface;
use GouveaTech\Storage\StoragePath;
use GouveaTech\Storage\WriteOptions;
use GouveaTech\Ui\Ui;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\TestCase;

/** Regressions for the defects reproduced by the independent P2 audit (GT-FRAMEWORK-070). */
final class AuditRegressionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-media-audit-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->root)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            if ($entry instanceof \SplFileInfo) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
        }
        rmdir($this->root);
    }

    /** D1: a failed no-clobber write must never delete an object created by another operation. */
    public function testFailedWriteNeverDeletesAnObjectOwnedByAnotherOperation(): void
    {
        $inner = new LocalStorage($this->root, createRoot: true);
        $racing = new AuditStorageDecorator($inner, raceWrites: true);

        try {
            (new MediaUploadService())->storeImage(self::upload(self::png(6, 4), 'photo.png'), $racing, 'tenant-1');
            self::fail('The racing write must fail.');
        } catch (FileAlreadyExistsException) {
        }

        self::assertCount(1, $racing->racedPaths);
        self::assertSame([], $racing->deletedPaths);
        self::assertSame('OTHER OPERATION OBJECT', $inner->read($racing->racedPaths[0]));
    }

    /** D1: on a storage without atomic writes the failure is reported and nothing is deleted. */
    public function testNonAtomicStorageFailureIsReportedWithoutDeleting(): void
    {
        $inner = new LocalStorage($this->root, createRoot: true);
        $failing = new AuditStorageDecorator($inner, failWrites: true, atomicWrites: false);

        try {
            (new MediaUploadService())->storeImage(self::upload(self::png(6, 4), 'photo.png'), $failing, 'tenant-1');
            self::fail('The failing write must be reported.');
        } catch (MediaStorageException $failure) {
            self::assertInstanceOf(StorageUnavailableException::class, $failure->getPrevious());
            self::assertStringContainsString('left in place', $failure->getMessage());
        }

        self::assertSame([], $failing->deletedPaths);
    }

    /** D2: GD silently pads a truncated JPEG; Media must reject it instead of persisting a damaged image. */
    public function testTruncatedJpegIsRejected(): void
    {
        $jpeg = self::noisyJpeg(64, 48, false);
        foreach ([0.95, 0.6, 0.3] as $fraction) {
            try {
                (new ImageProcessor())->process(substr($jpeg, 0, (int) (strlen($jpeg) * $fraction)));
                self::fail('A truncated JPEG must be rejected.');
            } catch (InvalidMediaException $rejected) {
                self::assertStringContainsString('JPEG', $rejected->getMessage());
            }
        }
    }

    /** D2: an EOI inside an embedded EXIF thumbnail must not hide the truncation of the main image. */
    public function testTruncatedJpegWithEmbeddedThumbnailIsRejected(): void
    {
        $thumbnail = self::noisyJpeg(8, 8, false);
        $main = self::noisyJpeg(64, 48, false);
        $app1 = "Exif\0\0" . "MM\0\x2A\0\0\0\x08\0\0\0\0\0\0" . $thumbnail;
        $withThumbnail = substr($main, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($main, 2);

        $complete = (new ImageProcessor())->process($withThumbnail);
        self::assertSame([64, 48], [$complete->width, $complete->height]);
        $this->expectException(InvalidMediaException::class);
        (new ImageProcessor())->process(substr($withThumbnail, 0, strlen($withThumbnail) - 200));
    }

    /** D2: complete baseline and progressive JPEGs, also with data after EOI, are still accepted. */
    public function testCompleteBaselineAndProgressiveJpegsAreAccepted(): void
    {
        foreach ([false, true] as $progressive) {
            $jpeg = self::noisyJpeg(64, 48, $progressive);
            self::assertSame(64, (new ImageProcessor())->process($jpeg)->width);
            self::assertSame(64, (new ImageProcessor())->process($jpeg . "trailing-bytes")->width);
        }
    }

    /**
     * D3: whenever the working-memory check admits an image under a restricted memory_limit, processing must
     * finish; otherwise the check must raise a controlled exception. A fatal "Allowed memory size" is a defect.
     */
    public function testRestrictedMemoryLimitNeverEndsInAFatalError(): void
    {
        $directory = $this->root;
        self::assertTrue(mkdir($directory, 0700, true));
        $fixtures = [
            'jpeg-to-jpeg' => [self::noisyJpeg(1200, 800, false), 'jpeg'],
            'png-alpha-to-jpeg' => [self::alphaPng(1200, 800), 'jpeg'],
            'png-to-png' => [self::alphaPng(1200, 800), 'source'],
            'jpeg-rotated-to-webp' => [self::withOrientation(self::noisyJpeg(1200, 800, true), 6), 'webp'],
        ];
        $script = $directory . DIRECTORY_SEPARATOR . 'run.php';
        file_put_contents($script, <<<'PHP'
            <?php
            require $argv[1];
            try {
                (new GouveaTech\Media\ImageProcessor())->process(
                    (string) file_get_contents($argv[2]),
                    new GouveaTech\Media\ImageTransform(format: GouveaTech\Media\ImageFormat::from($argv[3])),
                );
                echo 'processed';
            } catch (GouveaTech\Media\Exception\MediaLimitException) {
                echo 'limited';
            }
            PHP);
        $autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

        foreach ($fixtures as $name => [$bytes, $format]) {
            $input = $directory . DIRECTORY_SEPARATOR . $name . '.bin';
            file_put_contents($input, $bytes);
            $outcomes = [];
            for ($megabytes = 10; $megabytes <= 40; $megabytes += 2) {
                $process = proc_open(
                    [PHP_BINARY, '-d', 'memory_limit=' . $megabytes . 'M', '-d', 'display_errors=stdout', $script, $autoload, $input, $format],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                );
                self::assertIsResource($process);
                $output = (string) stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                self::assertContains(
                    trim($output),
                    ['processed', 'limited'],
                    $name . ' at memory_limit=' . $megabytes . 'M ended with: ' . substr(trim($output), 0, 300),
                );
                $outcomes[trim($output)] = true;
            }
            self::assertArrayHasKey('processed', $outcomes, $name . ' was never admitted inside the sweep.');
            self::assertArrayHasKey('limited', $outcomes, $name . ' was never limited inside the sweep.');
        }
    }

    /** D3: a 12-megapixel photo (4000x3000) fits the default limits, which also admit 12,000,000 pixels. */
    public function testDefaultLimitsAdmitAMaximumPixelCountPhotoWithoutResize(): void
    {
        $image = imagecreatetruecolor(4000, 3000);
        self::assertNotFalse($image);
        ob_start();
        imagejpeg($image, null, 60);
        $jpeg = (string) ob_get_clean();
        $previous = ini_set('memory_limit', '512M');
        try {
            $processed = (new ImageProcessor())->process($jpeg);
        } finally {
            ini_set('memory_limit', (string) $previous);
        }

        self::assertSame([4000, 3000], [$processed->width, $processed->height]);
    }

    /** D3 coverage: oversized encoder output is refused by size in the temporary stream, before being read. */
    public function testOversizedEncodedOutputIsRefusedBySize(): void
    {
        $processor = new ImageProcessor(new MediaLimits(maxOutputBytes: 2_000));

        $this->expectException(MediaLimitException::class);
        $this->expectExceptionMessage('output size limit');
        $processor->process(self::noisyJpeg(320, 240, false), new ImageTransform(format: ImageFormat::Png));
    }

    /** Orientation coverage: all eight EXIF orientations map every corner to its displayed position. */
    public function testEveryExifOrientationMapsPixelsToTheirDisplayedPosition(): void
    {
        foreach (range(1, 8) as $orientation) {
            $stored = self::quadrants();
            switch ($orientation) {
                case 2:
                    imageflip($stored, IMG_FLIP_HORIZONTAL);
                    break;
                case 3:
                    $stored = self::rotated($stored, 180);
                    break;
                case 4:
                    imageflip($stored, IMG_FLIP_VERTICAL);
                    break;
                case 5:
                    $stored = self::rotated($stored, 90);
                    imageflip($stored, IMG_FLIP_VERTICAL);
                    break;
                case 6:
                    $stored = self::rotated($stored, 90);
                    break;
                case 7:
                    $stored = self::rotated($stored, -90);
                    imageflip($stored, IMG_FLIP_VERTICAL);
                    break;
                case 8:
                    $stored = self::rotated($stored, -90);
                    break;
            }
            ob_start();
            imagejpeg($stored, null, 100);
            $jpeg = self::withOrientation((string) ob_get_clean(), $orientation);
            foreach ([ImageFormat::Jpeg, ImageFormat::Png, ImageFormat::Webp] as $format) {
                $processed = (new ImageProcessor())->process($jpeg, new ImageTransform(format: $format));
                self::assertSame('40x20:RGBW', self::corners($processed->bytes), 'orientation ' . $orientation);
            }
        }
    }

    /** D5: invisible-only or control-character text cannot become a legend, label or alternative text. */
    public function testPickerRejectsInvisibleAndControlCharacterText(): void
    {
        $scope = (new Ui())->scope();
        foreach (["\u{00A0}", "\u{200B}", "\u{3000}", "\u{FEFF}", "A\u{0085}B", "x\u{009B}31m"] as $text) {
            foreach (['label', 'alt', 'legend'] as $field) {
                try {
                    match ($field) {
                        'label' => new MediaChoice('one', $text, '/p.png'),
                        'alt' => new MediaChoice('one', 'Label', '/p.png', $text),
                        'legend' => (new MediaPicker())->render('media', $text, [], $scope),
                    };
                    self::fail($field . ' accepted ' . json_encode($text));
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        self::assertSame('', (new MediaChoice('one', 'Visível', '/p.png'))->alt);
        self::assertStringContainsString('Escolha', (new MediaPicker())->render('media', 'Escolha', [], $scope)->toString());
    }

    /** D6: the picker follows the Design System tokens, so light and dark themes stay legible. */
    public function testPickerStylesheetUsesDesignSystemColorTokens(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/resources/media-picker.css');
        $declarations = preg_match_all('/(?:^|[;{\s])((?:background|color|border|outline|accent-color)[a-z-]*)\s*:\s*([^;]+);/m', $css, $matches, PREG_SET_ORDER);

        self::assertGreaterThan(0, $declarations);
        foreach ($matches as [, $property, $value]) {
            if (preg_match('/#[0-9a-f]{3,8}\b/i', $value) === 1) {
                self::assertMatchesRegularExpression('/var\(--gt-color-[a-z-]+,\s*#[0-9a-f]{3,8}\)/i', $value, $property);
            }
        }
        self::assertStringContainsString('var(--gt-color-surface', $css);
        self::assertStringContainsString('var(--gt-color-text', $css);
    }

    private static function upload(string $bytes, string $name): UploadedFile
    {
        return new UploadedFile(Stream::create($bytes), strlen($bytes), UPLOAD_ERR_OK, $name, 'image/png');
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function alphaPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        mt_srand(11);
        for ($index = 0; $index < 400; $index++) {
            $color = imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 127));
            self::assertNotFalse($color);
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), $color);
        }
        ob_start();
        imagepng($image, null, 1);

        return (string) ob_get_clean();
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function noisyJpeg(int $width, int $height, bool $progressive): string
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        mt_srand($width * $height);
        for ($index = 0; $index < 300; $index++) {
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, 0xFFFFFF));
        }
        imageinterlace($image, $progressive);
        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }

    private static function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = "MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01" . pack('n', $orientation) . "\0\0\0\0\0\0";
        $app1 = "Exif\0\0" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    private static function quadrants(): \GdImage
    {
        $image = imagecreatetruecolor(40, 20);
        self::assertNotFalse($image);
        imagefilledrectangle($image, 0, 0, 19, 9, 0xFF0000);
        imagefilledrectangle($image, 20, 0, 39, 9, 0x00FF00);
        imagefilledrectangle($image, 0, 10, 19, 19, 0x0000FF);
        imagefilledrectangle($image, 20, 10, 39, 19, 0xFFFFFF);

        return $image;
    }

    private static function rotated(\GdImage $image, int $angle): \GdImage
    {
        $rotated = imagerotate($image, $angle, 0);
        self::assertInstanceOf(\GdImage::class, $rotated);

        return $rotated;
    }

    private static function corners(string $bytes): string
    {
        $image = imagecreatefromstring($bytes);
        self::assertInstanceOf(\GdImage::class, $image);
        $width = imagesx($image);
        $height = imagesy($image);
        $name = static function (int $x, int $y) use ($image): string {
            $value = imagecolorat($image, $x, $y);
            [$red, $green, $blue] = [($value >> 16) & 255, ($value >> 8) & 255, $value & 255];

            return match (true) {
                $red > 200 && $green > 200 && $blue > 200 => 'W',
                $red > 200 => 'R',
                $green > 200 => 'G',
                $blue > 200 => 'B',
                default => '?',
            };
        };

        return $width . 'x' . $height . ':' . $name(2, 2) . $name($width - 3, 2) . $name(2, $height - 3) . $name($width - 3, $height - 3);
    }
}

/** A storage decorator that injects a concurrent writer or a write failure and records deletions. */
final class AuditStorageDecorator implements StorageInterface
{
    /** @var list<StoragePath> */
    public array $racedPaths = [];
    /** @var list<string> */
    public array $deletedPaths = [];

    public function __construct(
        private readonly StorageInterface $inner,
        private readonly bool $raceWrites = false,
        private readonly bool $failWrites = false,
        private readonly bool $atomicWrites = true,
    ) {
    }

    public function capabilities(): Capabilities
    {
        $inner = $this->inner->capabilities();

        return new Capabilities(
            $this->atomicWrites,
            $inner->atomicMove,
            $inner->noClobberWrites,
            $inner->userMetadata,
            $inner->temporaryUrls,
            $inner->serverSideCopy,
        );
    }

    public function write(StoragePath|string $path, string $contents, ?WriteOptions $options = null): void
    {
        $path = $path instanceof StoragePath ? $path : StoragePath::of($path);
        if ($this->raceWrites) {
            $this->inner->write($path, 'OTHER OPERATION OBJECT');
            $this->racedPaths[] = $path;
        }
        if ($this->failWrites) {
            $this->inner->write($path, substr($contents, 0, 8));
            throw new StorageUnavailableException('Synthetic interrupted write.');
        }
        $this->inner->write($path, $contents, $options);
    }

    public function writeStream(StoragePath|string $path, $stream, ?WriteOptions $options = null): void
    {
        $this->inner->writeStream($path, $stream, $options);
    }

    public function read(StoragePath|string $path, ?int $maxBytes = null): string
    {
        return $this->inner->read($path, $maxBytes);
    }

    public function readStream(StoragePath|string $path)
    {
        return $this->inner->readStream($path);
    }

    public function exists(StoragePath|string $path): bool
    {
        return $this->inner->exists($path);
    }

    public function delete(StoragePath|string $path): void
    {
        $this->deletedPaths[] = $path instanceof StoragePath ? $path->value() : $path;
        $this->inner->delete($path);
    }

    public function copy(StoragePath|string $source, StoragePath|string $destination, ?WriteOptions $options = null): void
    {
        $this->inner->copy($source, $destination, $options);
    }

    public function move(StoragePath|string $source, StoragePath|string $destination, ?WriteOptions $options = null): void
    {
        $this->inner->move($source, $destination, $options);
    }

    public function list(StoragePath|string|null $prefix = null, ?ListOptions $options = null): ListPage
    {
        return $this->inner->list($prefix, $options);
    }

    public function metadata(StoragePath|string $path): FileMetadata
    {
        return $this->inner->metadata($path);
    }

    public function size(StoragePath|string $path): int
    {
        return $this->inner->size($path);
    }

    public function mimeType(StoragePath|string $path): string
    {
        return $this->inner->mimeType($path);
    }
}
