<?php

namespace App\Support;

/**
 * GTIN family check digit (EAN-8, UPC-A/GTIN-12, EAN-13, GTIN-14).
 */
final class Gtin
{
    public const LENGTHS = [8, 12, 13, 14];

    /** True when the code is all digits with a GTIN length (so a check digit applies). */
    public static function looksLikeGtin(string $code): bool
    {
        return ctype_digit($code) && in_array(strlen($code), self::LENGTHS, true);
    }

    public static function isValid(string $code): bool
    {
        if (! self::looksLikeGtin($code)) {
            return false;
        }

        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        // Weights 3,1,3,1… from the rightmost data digit.
        foreach (array_reverse($digits) as $i => $digit) {
            $sum += $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
    }
}
