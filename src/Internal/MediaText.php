<?php
declare(strict_types=1);

namespace GouveaTech\Media\Internal;

/** @internal Shared validation for visible and alternative text. */
final class MediaText
{
    private function __construct()
    {
    }

    /** Valid UTF-8, bounded, without C0/C1 controls, and not made only of whitespace or invisible characters. */
    public static function isValid(string $value, int $maxBytes, bool $allowEmpty): bool
    {
        if ($value === '') {
            return $allowEmpty;
        }

        return strlen($value) <= $maxBytes
            && preg_match('//u', $value) === 1
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) !== 1
            && preg_match('/[\x{80}-\x{9F}]/u', $value) !== 1
            && preg_match('/\A[\s\p{Z}\x{200B}-\x{200D}\x{2060}\x{FEFF}]*\z/u', $value) !== 1;
    }
}
