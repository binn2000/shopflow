<?php

namespace App\Pricing;

use App\Support\Money;
use InvalidArgumentException;

/**
 * A discount on a line or on the order (ADR-019): whole percent (1–100) or a fixed VND amount.
 */
final class Discount
{
    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public function __construct(public readonly string $type, public readonly int $value)
    {
        if (! in_array($type, [self::PERCENT, self::AMOUNT], true)) {
            throw new InvalidArgumentException("Unknown discount type [{$type}].");
        }
        if ($value < 0 || ($type === self::PERCENT && $value > 100)) {
            throw new InvalidArgumentException('Discount value out of range.');
        }
    }

    /**
     * @param  array{type: string, value: int}|null  $data
     */
    public static function fromArray(?array $data): ?self
    {
        return $data === null ? null : new self($data['type'], (int) $data['value']);
    }

    /** Amount taken off $base, never more than $base. */
    public function amountOf(int $base): int
    {
        $amount = $this->type === self::PERCENT
            ? Money::roundHalfUp($base * $this->value, 100)
            : $this->value;

        return min($amount, $base);
    }
}
