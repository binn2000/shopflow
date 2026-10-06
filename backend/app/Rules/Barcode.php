<?php

namespace App\Rules;

use App\Support\Gtin;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Printable code of letters, digits, dot, dash (Code 128 friendly).
 * All-digit codes of GTIN length (8/12/13/14) must have a valid check digit,
 * which catches mistyped EAN/UPC codes.
 */
class Barcode implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[A-Za-z0-9.\-]{1,64}$/', $value)) {
            $fail('The :attribute may only contain letters, numbers, dots and dashes (max 64).');

            return;
        }

        if (Gtin::looksLikeGtin($value) && ! Gtin::isValid($value)) {
            $fail('The :attribute has an invalid EAN/UPC check digit.');
        }
    }
}
