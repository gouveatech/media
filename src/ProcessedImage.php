<?php
declare(strict_types=1);

namespace GouveaTech\Media;

final class ProcessedImage
{
    public function __construct(
        public readonly string $bytes,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly int $width,
        public readonly int $height,
        public readonly string $sha256,
    ) {
    }
}
