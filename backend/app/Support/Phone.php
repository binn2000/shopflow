<?php

namespace App\Support;

/**
 * Vietnamese-friendly phone normalisation: keeps digits only and turns the +84 / 84 country prefix
 * into a leading 0, so "+84 912-345-678", "84912345678" and "0912 345 678" are the same number.
 */
final class Phone
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * For partial search input: an explicit "+84" prefix always becomes "0", even when the number
     * is incomplete ("+84 987 654" → "0987654"). Otherwise like normalize().
     */
    public static function normalizeForSearch(?string $input): ?string
    {
        if ($input !== null && str_starts_with(ltrim($input, " (\t"), '+84')) {
            $rest = preg_replace('/\D+/', '', substr(ltrim($input, " (\t"), 3)) ?? '';

            return '0'.$rest;
        }

        return self::normalize($input);
    }

    /** Plausible after normalisation: 9–11 digits starting with 0 (VN mobile/landline). */
    public static function isValid(string $normalized): bool
    {
        return (bool) preg_match('/^0\d{8,10}$/', $normalized);
    }
}
