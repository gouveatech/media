<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Media\Internal\MediaText;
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
        if (!MediaText::isValid($label, 240, false) || !MediaText::isValid($alt, 500, true)) {
            throw new InvalidArgumentException(
                'Media labels and alternative text must be valid, printable, visible UTF-8 within their size limits.',
            );
        }
        UrlPolicy::assertAllowed($previewUrl);
    }
}
