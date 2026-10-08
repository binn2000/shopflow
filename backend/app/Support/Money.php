<?php

namespace App\Support;

/**
 * Money is integer VND (ADR-013). Formatting is for display only.
 */
final class Money
{
    /** Max accepted amount in VND (fits unsigned BIGINT with large headroom). */
    public const MAX = 1_000_000_000_000;

    /**
     * THE rounding rule of ShopFlow (ADR-019): numerator / denominator rounded half up to a whole VND,
     * in integer arithmetic (no floats). Only for non-negative values.
     */
    public static function roundHalfUp(int $numerator, int $denominator): int
    {
        if ($numerator < 0 || $denominator <= 0) {
            throw new \InvalidArgumentException('roundHalfUp() expects a non-negative numerator and a positive denominator.');
        }

        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    public static function format(?int $amount): string
    {
        return $amount === null ? '—' : number_format($amount, 0, ',', '.').' ₫';
    }
}
