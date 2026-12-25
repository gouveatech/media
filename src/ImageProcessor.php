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

        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_string($detectedMime) || !isset(self::MIME_TO_FORMAT[$detectedMime])) {
            throw new InvalidMediaException('Only JPEG, PNG and WebP image bytes are accepted.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || $info['mime'] !== $detectedMime) {
            throw new InvalidMediaException('The image signature and decoded image format do not agree.');
        }
        $sourceWidth = $info[0];
        $sourceHeight = $info[1];
        $this->assertDimensions($sourceWidth, $sourceHeight, 'input');
        $this->assertWorkingSet($sourceWidth, $sourceHeight, $transform);

        $source = @imagecreatefromstring($bytes);
        if (!$source instanceof GdImage) {
            throw new InvalidMediaException('The image decoder rejected the supplied bytes.');
        }

        if ($detectedMime === 'image/jpeg') {
            $source = $this->applyOrientation($source, self::jpegOrientation($bytes));
        }
        [$left, $top, $cropWidth, $cropHeight] = $this->cropBounds($source, $transform?->crop);
        [$targetWidth, $targetHeight] = $this->targetDimensions(
            $cropWidth,
            $cropHeight,
            $transform?->width,
            $transform?->height,
        );
        $this->assertDimensions($targetWidth, $targetHeight, 'output');
        $destination = $this->resample($source, $left, $top, $cropWidth, $cropHeight, $targetWidth, $targetHeight);
        $options = $transform ?? new ImageTransform();
        $format = $options->format;
        if ($format === ImageFormat::Source) {
            $format = self::MIME_TO_FORMAT[$detectedMime];
        }
        $encoded = $this->encode($destination, $format, $options->quality);

        if (strlen($encoded) > $this->limits->maxOutputBytes) {
            throw new MediaLimitException('The processed image exceeds the configured output size limit.');
        }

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
    private function cropBounds(GdImage $source, ?CropRectangle $crop): array
    {
        $width = imagesx($source);
        $height = imagesy($source);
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

    private function resample(GdImage $source, int $left, int $top, int $width, int $height, int $targetWidth, int $targetHeight): GdImage
    {
        if ($targetWidth < 1 || $targetHeight < 1) {
            throw new MediaLimitException('The target image dimensions must be positive.');
        }
        $destination = imagecreatetruecolor($targetWidth, $targetHeight);
        if (!$destination instanceof GdImage) {
            throw new MediaProcessingUnavailableException('GD could not allocate the bounded output image.');
        }
        $transparent = imagecolorallocatealpha($destination, 0, 0, 0, 127);
        if ($transparent === false) {
            throw new MediaProcessingUnavailableException('GD could not allocate the transparent image background.');
        }
        if (!imagefill($destination, 0, 0, $transparent)
            || !imagealphablending($destination, false)
            || !imagesavealpha($destination, true)
        ) {
            throw new MediaProcessingUnavailableException('GD could not prepare the bounded output image.');
        }
        if (!@imagecopyresampled($destination, $source, 0, 0, $left, $top, $targetWidth, $targetHeight, $width, $height)) {
            throw new MediaProcessingUnavailableException('GD could not resample the image.');
        }

        return $destination;
    }

    private function encode(GdImage $image, ImageFormat $format, int $quality): string
    {
        if ($format === ImageFormat::Webp && (!function_exists('imagewebp') || !(gd_info()['WebP Support'] ?? false))) {
            throw new MediaProcessingUnavailableException('This GD build does not support WebP encoding.');
        }
        $background = null;
        if ($format === ImageFormat::Jpeg) {
            $background = imagecreatetruecolor(imagesx($image), imagesy($image));
            if (!$background instanceof GdImage) {
                throw new MediaProcessingUnavailableException('GD could not allocate the JPEG background.');
            }
            $white = imagecolorallocate($background, 255, 255, 255);
            if ($white === false) {
                throw new MediaProcessingUnavailableException('GD could not allocate the JPEG background color.');
            }
            if (!imagefill($background, 0, 0, $white)
                || !imagecopy($background, $image, 0, 0, 0, 0, imagesx($image), imagesy($image))
            ) {
                throw new MediaProcessingUnavailableException('GD could not flatten the transparent image onto white.');
            }
            $image = $background;
        }

        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $success = match ($format) {
                ImageFormat::Jpeg => @imagejpeg($image, null, $quality),
                ImageFormat::Png => @imagepng($image, null, (int) round((100 - $quality) * 9 / 100)),
                ImageFormat::Webp => @imagewebp($image, null, $quality),
                ImageFormat::Source => false,
            };
            $bytes = ob_get_clean();
        } catch (\Throwable $failure) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            throw new MediaProcessingUnavailableException('GD could not encode the processed image.', 0, $failure);
        }
        if (!$success || !is_string($bytes) || $bytes === '') {
            throw new MediaProcessingUnavailableException('GD could not encode the processed image.');
        }

        return $bytes;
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

    private function assertWorkingSet(int $width, int $height, ?ImageTransform $transform): void
    {
        $targetWidth = $width;
        $targetHeight = $height;
        if ($transform !== null && $transform->width !== null && $transform->height !== null) {
            $targetWidth = min($transform->width, $width);
            $targetHeight = min($transform->height, $height);
        }
        $sourcePixels = $width * $height;
        $targetPixels = $targetWidth * $targetHeight;
        $reservedOverheadBytes = 2_097_152;
        if ($this->limits->maxWorkingBytes <= $reservedOverheadBytes) {
            throw new MediaLimitException('The configured working-memory budget is too small for image processing.');
        }
        $maxWorkingPixelUnits = intdiv($this->limits->maxWorkingBytes - $reservedOverheadBytes, 4);
        if ($sourcePixels > intdiv($maxWorkingPixelUnits, 2)
            || $targetPixels > $maxWorkingPixelUnits - ($sourcePixels * 2)
        ) {
            throw new MediaLimitException('The image exceeds the configured working-memory budget.');
        }
        $memoryLimit = self::parseBytes((string) ini_get('memory_limit'));
        $estimatedWorkingBytes = (($sourcePixels * 2) + $targetPixels) * 4 + $reservedOverheadBytes;
        if ($memoryLimit !== null && memory_get_usage(true) + $estimatedWorkingBytes > $memoryLimit) {
            throw new MediaLimitException('The image cannot be processed inside the current PHP memory limit.');
        }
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
