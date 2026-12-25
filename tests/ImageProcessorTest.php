<?php
declare(strict_types=1);

namespace GouveaTech\Media\Tests;

use GouveaTech\Media\CropRectangle;
use GouveaTech\Media\Exception\InvalidMediaException;
use GouveaTech\Media\Exception\MediaLimitException;
use GouveaTech\Media\ImageFormat;
use GouveaTech\Media\ImageProcessor;
use GouveaTech\Media\ImageTransform;
use GouveaTech\Media\MediaLimits;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase
{
    public function testResizesAndReencodesPng(): void
    {
        $processed = (new ImageProcessor())->process(self::png(10, 5), new ImageTransform(4, 4, format: ImageFormat::Png));
        $size = getimagesizefromstring($processed->bytes);

        self::assertSame('image/png', $processed->mimeType);
        self::assertSame('png', $processed->extension);
        self::assertSame(4, $processed->width);
        self::assertSame(2, $processed->height);
        self::assertIsArray($size);
        self::assertSame([4, 2], [$size[0], $size[1]]);
        self::assertSame(hash('sha256', $processed->bytes), $processed->sha256);
    }

    public function testCropsWithinOrientedImageBounds(): void
    {
        $processed = (new ImageProcessor())->process(
            self::png(10, 5),
            new ImageTransform(crop: new CropRectangle(2, 1, 5, 4), format: ImageFormat::Jpeg),
        );

        self::assertSame('image/jpeg', $processed->mimeType);
        self::assertSame([5, 4], [$processed->width, $processed->height]);
    }

    public function testRejectsCropOutsideSourceBounds(): void
    {
        $this->expectException(InvalidMediaException::class);
        (new ImageProcessor())->process(self::png(10, 5), new ImageTransform(crop: new CropRectangle(8, 4, 4, 4)));
    }

    public function testRejectsNonImageAndMismatchedContent(): void
    {
        $this->expectException(InvalidMediaException::class);
        (new ImageProcessor())->process("<svg/onload=alert(1)>");
    }

    public function testRejectsPixelBombBeforeDecode(): void
    {
        $processor = new ImageProcessor(new MediaLimits(maxPixels: 100));

        $this->expectException(MediaLimitException::class);
        $processor->process(self::png(20, 20));
    }

    public function testRejectsAnUnusableWorkingMemoryBudget(): void
    {
        $processor = new ImageProcessor(new MediaLimits(maxWorkingBytes: 1_000_000));

        $this->expectException(MediaLimitException::class);
        $processor->process(self::png(2, 2));
    }

    public function testNormalizesExifOrientationAndRemovesMetadata(): void
    {
        foreach (range(1, 8) as $orientation) {
            $processed = (new ImageProcessor())->process(self::withOrientation(self::jpeg(2, 3), $orientation));
            $expected = $orientation >= 5 ? [3, 2] : [2, 3];

            self::assertSame($expected, [$processed->width, $processed->height]);
            self::assertStringNotContainsString('Exif', $processed->bytes);
        }
    }

    public function testCreatesWebpWhenTheInstalledGdBuildSupportsIt(): void
    {
        self::assertTrue((bool) (gd_info()['WebP Support'] ?? false));
        $processed = (new ImageProcessor())->process(self::png(4, 3), new ImageTransform(format: ImageFormat::Webp));

        self::assertSame('image/webp', $processed->mimeType);
        self::assertSame('webp', $processed->extension);
        self::assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($processed->bytes));
    }

    private static function png(int $width, int $height): string
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Test image dimensions must be positive.');
        }
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        $color = imagecolorallocate($image, 40, 90, 140);
        self::assertNotFalse($color);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);

        return $bytes;
    }

    private static function jpeg(int $width, int $height): string
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Test image dimensions must be positive.');
        }
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        $color = imagecolorallocate($image, 80, 120, 160);
        self::assertNotFalse($color);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);

        return $bytes;
    }

    private static function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'II' . pack('v', 42) . pack('V', 8)
            . pack('v', 1)
            . pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', $orientation) . pack('v', 0)
            . pack('V', 0);
        $payload = "Exif\0\0" . $tiff;
        $segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;

        return substr($jpeg, 0, 2) . $segment . substr($jpeg, 2);
    }
}
