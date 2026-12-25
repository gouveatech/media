<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use InvalidArgumentException;

final class CropRectangle
{
    public function __construct(
        public readonly int $x,
        public readonly int $y,
        public readonly int $width,
        public readonly int $height,
    ) {
        if ($x < 0 || $y < 0 || $width < 1 || $height < 1) {
            throw new InvalidArgumentException('A crop rectangle must have non-negative coordinates and positive dimensions.');
        }
    }
}
