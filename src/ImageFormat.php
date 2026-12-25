<?php
declare(strict_types=1);

namespace GouveaTech\Media;

enum ImageFormat: string
{
    case Source = 'source';
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Webp = 'webp';

    public function mimeType(): ?string
    {
        return match ($this) {
            self::Source => null,
            self::Jpeg => 'image/jpeg',
            self::Png => 'image/png',
            self::Webp => 'image/webp',
        };
    }

    public function extension(): ?string
    {
        return match ($this) {
            self::Source => null,
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
        };
    }
}
