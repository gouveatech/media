<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use InvalidArgumentException;

final class MediaLimits
{
    public function __construct(
        public readonly int $maxInputBytes = 16_777_216,
        public readonly int $maxOutputBytes = 20_971_520,
        public readonly int $maxDimension = 6_000,
        public readonly int $maxPixels = 12_000_000,
        public readonly int $maxWorkingBytes = 134_217_728,
    ) {
        if ($maxInputBytes < 1 || $maxOutputBytes < 1 || $maxDimension < 1 || $maxPixels < 1 || $maxWorkingBytes < 1) {
            throw new InvalidArgumentException('Media processing limits must all be positive.');
        }
    }
}
