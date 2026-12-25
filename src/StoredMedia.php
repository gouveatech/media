<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Storage\StoragePath;

final class StoredMedia
{
    public function __construct(
        public readonly StoragePath $path,
        public readonly int $size,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly int $width,
        public readonly int $height,
        public readonly string $sha256,
        public readonly ?string $clientFilename,
    ) {
    }
}
