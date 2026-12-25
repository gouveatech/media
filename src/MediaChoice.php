<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Ui\Html\UrlPolicy;
use InvalidArgumentException;

final class MediaChoice
{
    public function __construct(
        public readonly string $value,
        public readonly string $label,
        public readonly string $previewUrl,
        public readonly string $alt = '',
    ) {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $value) !== 1) {
            throw new InvalidArgumentException('A media choice value must be a short stable identifier.');
        }
        foreach ([$label, $alt] as $text) {
            if (preg_match('//u', $text) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1) {
                throw new InvalidArgumentException('Media labels and alternative text must be valid, printable UTF-8.');
            }
        }
        if (trim($label) === '' || strlen($label) > 240 || strlen($alt) > 500) {
            throw new InvalidArgumentException('Media labels must be non-empty and within their documented size limits.');
        }
        UrlPolicy::assertAllowed($previewUrl);
    }
}
