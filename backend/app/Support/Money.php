<?php

namespace App\Support;

/**
 * Money is integer VND (ADR-013). Formatting is for display only.
 */
final class Money
{
    /** Max accepted amount in VND (fits unsigned BIGINT with large headroom). */
    public const MAX = 1_000_000_000_000;

    public static function format(?int $amount): string
    {
        return $amount === null ? '—' : number_format($amount, 0, ',', '.').' ₫';
    }
}
