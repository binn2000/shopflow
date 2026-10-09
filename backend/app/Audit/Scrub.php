<?php

namespace App\Audit;

/**
 * Makes values safe to store in the audit trail: secrets are replaced by "[redacted]" (the key stays, so a
 * password change is visible without its value) and long text is cut.
 */
final class Scrub
{
    private const SECRET_KEY = '/pass(word)?|secret|token|authorization|api[_-]?key|signature/i';

    private const MAX_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function values(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            $clean[$key] = preg_match(self::SECRET_KEY, (string) $key) === 1 ? '[redacted]' : self::value($value);
        }

        return $clean;
    }

    private static function value(mixed $value): mixed
    {
        if (is_array($value)) {
            return self::values($value);
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }
        if (is_string($value) && mb_strlen($value) > self::MAX_LENGTH) {
            return mb_substr($value, 0, self::MAX_LENGTH).'…';
        }

        return is_scalar($value) || $value === null ? $value : (string) json_encode($value);
    }
}
