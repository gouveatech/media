<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Media\Exception\InvalidMediaException;
use GouveaTech\Media\Exception\MediaLimitException;
use GouveaTech\Media\Exception\MediaProcessingUnavailableException;
use GdImage;

/** Decodes only bounded, byte-identified raster images and re-encodes them without source metadata. */
final class ImageProcessor
{
    private const MIME_TO_FORMAT = [
        'image/jpeg' => ImageFormat::Jpeg,
        'image/png' => ImageFormat::Png,
        'image/webp' => ImageFormat::Webp,
    ];

    private const RESERVED_OVERHEAD_BYTES = 4_194_304;
    private const TEMP_STREAM_MEMORY_BYTES = 1_048_576;
    private const SMALL_BINS = [
        8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 384, 448, 512,
        640, 768, 896, 1024, 1280, 1536, 1792, 2048, 2560, 3072,
    ];

    public function __construct(private readonly MediaLimits $limits = new MediaLimits())
    {
    }

    public function process(string $bytes, ?ImageTransform $transform = null): ProcessedImage
    {
        if (!extension_loaded('gd')) {
            throw new MediaProcessingUnavailableException('Image processing requires ext-gd.');
        }
        if (strlen($bytes) < 12) {
            throw new InvalidMediaException('The image data is incomplete.');
        }
        if (strlen($bytes) > $this->limits->maxInputBytes) {
            throw new MediaLimitException('The image exceeds the configured input size limit.');
        }

        // Byte inspection (finfo and the image header parser) needs a few MiB of its own.
        $this->assertMemoryHeadroom(self::RESERVED_OVERHEAD_BYTES);
        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_string($detectedMime) || !isset(self::MIME_TO_FORMAT[$detectedMime])) {
            throw new InvalidMediaException('Only JPEG, PNG and WebP image bytes are accepted.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || $info['mime'] !== $detectedMime) {
            throw new InvalidMediaException('The image signature and decoded image format do not agree.');
        }
        if (!self::gdSupports(self::MIME_TO_FORMAT[$detectedMime])) {
            throw new MediaProcessingUnavailableException('This GD build cannot decode ' . $detectedMime . ' images.');
        }
        $sourceWidth = $info[0];
        $sourceHeight = $info[1];
        $this->assertDimensions($sourceWidth, $sourceHeight, 'input');
        $orientation = 1;
        if ($detectedMime === 'image/jpeg') {
            // GD pads a truncated JPEG with gray rows instead of failing, so completeness is checked structurally.
            self::assertCompleteJpeg($bytes);
            $orientation = self::jpegOrientation($bytes);
        }
        [$orientedWidth, $orientedHeight] = $orientation >= 5 ? [$sourceHeight, $sourceWidth] : [$sourceWidth, $sourceHeight];
        [$left, $top, $cropWidth, $cropHeight] = $this->cropBounds($orientedWidth, $orientedHeight, $transform?->crop);
        [$targetWidth, $targetHeight] = $this->targetDimensions(
            $cropWidth,
            $cropHeight,
            $transform?->width,
            $transform?->height,
        );
        $this->assertDimensions($targetWidth, $targetHeight, 'output');
        $options = $transform ?? new ImageTransform();
        $format = $options->format;
        if ($format === ImageFormat::Source) {
            $format = self::MIME_TO_FORMAT[$detectedMime];
        }
        $this->assertWorkingSet(
            $sourceWidth,
            $sourceHeight,
            $targetWidth,
            $targetHeight,
            strlen($bytes),
            $detectedMime === 'image/png',
            in_array($orientation, [3, 5, 6, 7, 8], true),
            $format,
        );

        $source = @imagecreatefromstring($bytes);
        if (!$source instanceof GdImage) {
            throw new InvalidMediaException('The image decoder rejected the supplied bytes.');
        }
        $source = $this->applyOrientation($source, $orientation);
        if (imagesx($source) !== $orientedWidth || imagesy($source) !== $orientedHeight) {
            throw new InvalidMediaException('The decoded image dimensions do not match the image header.');
        }
        $destination = $this->resample(
            $source,
            $left,
            $top,
            $cropWidth,
            $cropHeight,
            $targetWidth,
            $targetHeight,
            $format === ImageFormat::Jpeg,
        );
        // Release the decoded source before encoding so the source and the encoder buffers never coexist.
        unset($source);
        $encoded = $this->encode($destination, $format, $options->quality);
        unset($destination);

        return new ProcessedImage(
            $encoded,
            (string) $format->mimeType(),
            (string) $format->extension(),
            $targetWidth,
            $targetHeight,
            hash('sha256', $encoded),
        );
    }

    /** @return array{int, int, int, int} */
    private function cropBounds(int $width, int $height, ?CropRectangle $crop): array
    {
        if ($crop === null) {
            return [0, 0, $width, $height];
        }
        if ($crop->x > $width || $crop->y > $height || $crop->width > $width - $crop->x || $crop->height > $height - $crop->y) {
            throw new InvalidMediaException('The crop rectangle is outside the oriented image bounds.');
        }

        return [$crop->x, $crop->y, $crop->width, $crop->height];
    }

    /** @return array{int, int} */
    private function targetDimensions(int $sourceWidth, int $sourceHeight, ?int $width, ?int $height): array
    {
        if ($width === null || $height === null) {
            return [$sourceWidth, $sourceHeight];
        }
        $scale = min($width / $sourceWidth, $height / $sourceHeight, 1.0);
        return [max(1, (int) floor($sourceWidth * $scale)), max(1, (int) floor($sourceHeight * $scale))];
    }

    private function resample(
        GdImage $source,
        int $left,
        int $top,
        int $width,
        int $height,
        int $targetWidth,
        int $targetHeight,
        bool $opaqueWhite,
    ): GdImage {
        if ($targetWidth < 1 || $targetHeight < 1) {
            throw new MediaLimitException('The target image dimensions must be positive.');
        }
        $destination = imagecreatetruecolor($targetWidth, $targetHeight);
        if (!$destination instanceof GdImage) {
            throw new MediaProcessingUnavailableException('GD could not allocate the bounded output image.');
        }
        if ($opaqueWhite) {
            // JPEG has no alpha channel: composite transparent pixels onto white while resampling, without a
            // second full-size background image. imagefill() is avoided: its flood-fill stack is as large as the
            // raw image.
            $white = imagecolorallocate($destination, 255, 255, 255);
            if ($white === false
                || !imagefilledrectangle($destination, 0, 0, $targetWidth - 1, $targetHeight - 1, $white)
                || !imagealphablending($destination, true)
            ) {
                throw new MediaProcessingUnavailableException('GD could not prepare the opaque output image.');
            }
        } else {
            $transparent = imagecolorallocatealpha($destination, 0, 0, 0, 127);
            if ($transparent === false
                || !imagealphablending($destination, false)
                || !imagefilledrectangle($destination, 0, 0, $targetWidth - 1, $targetHeight - 1, $transparent)
                || !imagesavealpha($destination, true)
            ) {
                throw new MediaProcessingUnavailableException('GD could not prepare the bounded output image.');
            }
        }
        if (!@imagecopyresampled($destination, $source, 0, 0, $left, $top, $targetWidth, $targetHeight, $width, $height)) {
            throw new MediaProcessingUnavailableException('GD could not resample the image.');
        }

        return $destination;
    }

    private function encode(GdImage $image, ImageFormat $format, int $quality): string
    {
        if (!self::gdSupports($format)) {
            throw new MediaProcessingUnavailableException('This GD build does not support ' . (string) $format->mimeType() . ' encoding.');
        }
        // Encode into a temporary stream: GD writes JPEG and PNG straight to it, and an oversized result is
        // rejected by size before it is ever loaded into PHP memory.
        $stream = fopen('php://temp/maxmemory:' . self::TEMP_STREAM_MEMORY_BYTES, 'w+b');
        if (!is_resource($stream)) {
            throw new MediaProcessingUnavailableException('A temporary stream for the encoded image could not be opened.');
        }
        try {
            try {
                $success = match ($format) {
                    ImageFormat::Jpeg => @imagejpeg($image, $stream, $quality),
                    ImageFormat::Png => @imagepng($image, $stream, (int) round((100 - $quality) * 9 / 100)),
                    ImageFormat::Webp => @imagewebp($image, $stream, $quality),
                    ImageFormat::Source => false,
                };
            } catch (\Throwable $failure) {
                throw new MediaProcessingUnavailableException('GD could not encode the processed image.', 0, $failure);
            }
            $status = $success ? fstat($stream) : false;
            if (!is_array($status) || $status['size'] < 1) {
                throw new MediaProcessingUnavailableException('GD could not encode the processed image.');
            }
            if ($status['size'] > $this->limits->maxOutputBytes) {
                throw new MediaLimitException('The processed image exceeds the configured output size limit.');
            }
            $bytes = rewind($stream) ? stream_get_contents($stream) : false;
        } finally {
            fclose($stream);
        }
        if (!is_string($bytes) || strlen($bytes) !== $status['size']) {
            throw new MediaProcessingUnavailableException('The encoded image could not be read back completely.');
        }

        return $bytes;
    }

    /** Whether the installed GD build reads and writes the format; WebP and JPEG are optional GD features. */
    private static function gdSupports(ImageFormat $format): bool
    {
        $info = gd_info();

        return match ($format) {
            ImageFormat::Jpeg => function_exists('imagejpeg') && (bool) ($info['JPEG Support'] ?? false),
            ImageFormat::Png => function_exists('imagepng') && (bool) ($info['PNG Support'] ?? false),
            ImageFormat::Webp => function_exists('imagewebp') && (bool) ($info['WebP Support'] ?? false),
            ImageFormat::Source => false,
        };
    }

    private function assertDimensions(int $width, int $height, string $kind): void
    {
        if ($width < 1 || $height < 1 || $width > $this->limits->maxDimension || $height > $this->limits->maxDimension) {
            throw new MediaLimitException('The image ' . $kind . ' dimensions exceed the configured limit.');
        }
        if ($width > intdiv($this->limits->maxPixels, $height)) {
            throw new MediaLimitException('The image ' . $kind . ' pixel count exceeds the configured limit.');
        }
    }

    /**
     * Rejects work whose peak GD memory would not fit the configured budget or the PHP memory_limit.
     *
     * GD's bundled allocator counts toward memory_limit, so an under-estimate becomes a fatal error instead of a
     * controlled exception. The estimate is the largest of the processing stages: decode (a copy of the input,
     * plus a full RGBA row buffer for PNG), orientation (source and rotated copy), resample (source and target)
     * and encode (target, the RGBA copy that PNG and WebP encoders make, and the encoded result).
     */
    private function assertWorkingSet(
        int $sourceWidth,
        int $sourceHeight,
        int $targetWidth,
        int $targetHeight,
        int $inputBytes,
        bool $png,
        bool $rotates,
        ImageFormat $format,
    ): void {
        $reservedOverheadBytes = self::RESERVED_OVERHEAD_BYTES;
        if ($this->limits->maxWorkingBytes <= $reservedOverheadBytes) {
            throw new MediaLimitException('The configured working-memory budget is too small for image processing.');
        }
        $source = self::imageBytes($sourceWidth, $sourceHeight);
        $target = self::imageBytes($targetWidth, $targetHeight);
        $decode = $source + self::bufferBytes($inputBytes);
        if ($png) {
            $decode += self::bufferBytes($sourceWidth * $sourceHeight * 4) + self::bufferBytes($sourceHeight * 8);
        }
        $orient = $rotates ? $source * 2 : $source;
        $resample = $source + $target;
        $encodedBound = intdiv($targetWidth * $targetHeight * 4 * 21, 20) + 1_048_576;
        $encode = $target
            + ($format === ImageFormat::Jpeg ? 0 : $target)
            + self::bufferBytes(min($encodedBound, $this->limits->maxOutputBytes));
        $estimatedWorkingBytes = max($decode, $orient, $resample, $encode) + $reservedOverheadBytes;
        if ($estimatedWorkingBytes > $this->limits->maxWorkingBytes) {
            throw new MediaLimitException('The image exceeds the configured working-memory budget.');
        }
        $this->assertMemoryHeadroom($estimatedWorkingBytes);
    }

    private function assertMemoryHeadroom(int $bytes): void
    {
        $memoryLimit = self::parseBytes((string) ini_get('memory_limit'));
        if ($memoryLimit !== null && memory_get_usage(true) + $bytes > $memoryLimit) {
            throw new MediaLimitException('The image cannot be processed inside the current PHP memory limit.');
        }
    }

    /**
     * Real allocator footprint of a GD truecolor image. GD allocates one block per row; the PHP allocator rounds a
     * row to a small-size bin (up to 3 KiB) or to whole 4 KiB pages, and page runs never span a 2 MiB chunk.
     */
    private static function imageBytes(int $width, int $height): int
    {
        $row = $width * 4;
        if ($row <= 3072) {
            foreach (self::SMALL_BINS as $bin) {
                if ($bin >= $row) {
                    $row = $bin;
                    break;
                }
            }
            $rows = intdiv(($row * $height * 512) + 510, 511);
        } else {
            $pages = intdiv($row + 4095, 4096);
            $rowsPerChunk = intdiv(511, $pages);
            $rows = intdiv($height + $rowsPerChunk - 1, $rowsPerChunk) * 2_097_152;
        }

        return $rows + self::bufferBytes($height * 8);
    }

    /** Real allocator footprint of one contiguous block, rounded up to whole pages or whole 2 MiB chunks. */
    private static function bufferBytes(int $bytes): int
    {
        if ($bytes <= 3072) {
            return 3072;
        }
        if ($bytes <= 2_093_056) {
            return intdiv($bytes + 4095, 4096) * 4096;
        }

        return intdiv($bytes + 2_097_151, 2_097_152) * 2_097_152;
    }

    private static function parseBytes(string $value): ?int
    {
        if ($value === '' || $value === '-1') {
            return null;
        }
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;
        return match ($unit) {
            'g' => $number * 1_073_741_824,
            'm' => $number * 1_048_576,
            'k' => $number * 1_024,
            default => $number,
        };
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        if ($orientation === 2 || $orientation === 4) {
            if (!imageflip($image, $orientation === 2 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL)) {
                throw new MediaProcessingUnavailableException('GD could not normalize the JPEG orientation.');
            }
        } elseif ($orientation === 3) {
            $image = $this->rotate($image, 180);
        } elseif ($orientation === 5) {
            $rotated = $this->rotate($image, 90);
            if (!imageflip($rotated, IMG_FLIP_VERTICAL)) {
                throw new MediaProcessingUnavailableException('GD could not normalize the JPEG orientation.');
            }
            $image = $rotated;
        } elseif ($orientation === 6) {
            $image = $this->rotate($image, -90);
        } elseif ($orientation === 7) {
            $rotated = $this->rotate($image, -90);
            if (!imageflip($rotated, IMG_FLIP_VERTICAL)) {
                throw new MediaProcessingUnavailableException('GD could not normalize the JPEG orientation.');
            }
            $image = $rotated;
        } elseif ($orientation === 8) {
            $image = $this->rotate($image, 90);
        }

        return $image;
    }

    private function rotate(GdImage $image, int $angle): GdImage
    {
        $background = imagecolorallocatealpha($image, 0, 0, 0, 127);
        if ($background === false) {
            throw new MediaProcessingUnavailableException('GD could not allocate the JPEG orientation background.');
        }
        $rotated = @imagerotate($image, $angle, $background);
        if (!$rotated instanceof GdImage) {
            throw new MediaProcessingUnavailableException('GD could not normalize the JPEG orientation.');
        }
        return $rotated;
    }

    /** Walks the JPEG marker structure, including entropy-coded scans, and requires an EOI marker. */
    private static function assertCompleteJpeg(string $bytes): void
    {
        $length = strlen($bytes);
        if (substr($bytes, 0, 2) !== "\xFF\xD8") {
            throw new InvalidMediaException('The JPEG data does not start with a JPEG header.');
        }
        $offset = 2;
        $inScan = false;
        while ($offset < $length) {
            if ($inScan) {
                $next = strpos($bytes, "\xFF", $offset);
                if ($next === false) {
                    break;
                }
                $offset = $next;
            } elseif (ord($bytes[$offset]) !== 0xFF) {
                throw new InvalidMediaException('The JPEG marker structure is invalid.');
            }
            while ($offset < $length && ord($bytes[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $length) {
                break;
            }
            $marker = ord($bytes[$offset++]);
            if ($marker === 0xD9) {
                return;
            }
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }
            if ($offset + 2 > $length) {
                break;
            }
            $segmentLength = (ord($bytes[$offset]) << 8) | ord($bytes[$offset + 1]);
            if ($segmentLength < 2 || $offset + $segmentLength > $length) {
                break;
            }
            $offset += $segmentLength;
            $inScan = $marker === 0xDA;
        }

        throw new InvalidMediaException('The JPEG data is truncated or incomplete.');
    }

    private static function jpegOrientation(string $bytes): int
    {
        if (substr($bytes, 0, 2) !== "\xFF\xD8") {
            return 1;
        }
        $length = strlen($bytes);
        $offset = 2;
        while ($offset + 4 <= $length && ord($bytes[$offset]) === 0xFF) {
            while ($offset < $length && ord($bytes[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $length) {
                return 1;
            }
            $marker = ord($bytes[$offset++]);
            if ($marker === 0xDA || $marker === 0xD9) {
                return 1;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }
            if ($offset + 2 > $length) {
                return 1;
            }
            $segmentHeader = unpack('nlength', substr($bytes, $offset, 2));
            if (!is_array($segmentHeader) || !is_int($segmentHeader['length'] ?? null)) {
                return 1;
            }
            $segmentLength = $segmentHeader['length'];
            if ($segmentLength < 2 || $offset + $segmentLength > $length) {
                return 1;
            }
            $segmentStart = $offset + 2;
            $segmentEnd = $offset + $segmentLength;
            if ($marker === 0xE1 && substr($bytes, $segmentStart, 6) === "Exif\0\0") {
                $orientation = self::readTiffOrientation($bytes, $segmentStart + 6, $segmentEnd);
                return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
            }
            $offset = $segmentEnd;
        }

        return 1;
    }

    private static function readTiffOrientation(string $bytes, int $start, int $end): int
    {
        if ($start + 8 > $end) {
            return 1;
        }
        $order = substr($bytes, $start, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return 1;
        }
        $littleEndian = $order === 'II';
        $u16 = static function (int $position) use ($littleEndian, $bytes): int {
            return $littleEndian
                ? (ord($bytes[$position]) | (ord($bytes[$position + 1]) << 8))
                : ((ord($bytes[$position]) << 8) | ord($bytes[$position + 1]));
        };
        $u32 = static function (int $position) use ($littleEndian, $bytes): int {
            return $littleEndian
                ? (ord($bytes[$position]) | (ord($bytes[$position + 1]) << 8) | (ord($bytes[$position + 2]) << 16) | (ord($bytes[$position + 3]) << 24))
                : ((ord($bytes[$position]) << 24) | (ord($bytes[$position + 1]) << 16) | (ord($bytes[$position + 2]) << 8) | ord($bytes[$position + 3]));
        };
        if ($u16($start + 2) !== 42) {
            return 1;
        }
        $ifd = $start + $u32($start + 4);
        if ($ifd + 2 > $end) {
            return 1;
        }
        $entries = min($u16($ifd), intdiv(max(0, $end - ($ifd + 2)), 12));
        for ($index = 0; $index < $entries; $index++) {
            $entry = $ifd + 2 + ($index * 12);
            if ($u16($entry) === 0x0112 && $u16($entry + 2) === 3 && $u32($entry + 4) === 1) {
                return $u16($entry + 8);
            }
        }

        return 1;
    }
}
