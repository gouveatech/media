<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use InvalidArgumentException;

final class ImageTransform
{
    public function __construct(
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?CropRectangle $crop = null,
        public readonly ImageFormat $format = ImageFormat::Source,
        public readonly int $quality = 82,
    ) {
        if (($width === null) !== ($height === null) || ($width !== null && ($width < 1 || $height < 1))) {
            throw new InvalidArgumentException('Target width and height must both be null or positive integers.');
        }
        if ($quality < 1 || $quality > 100) {
            throw new InvalidArgumentException('Image quality must be between 1 and 100.');
        }
    }
}
