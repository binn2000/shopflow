<?php

namespace App\Pricing;

use App\Models\User;

/**
 * Who may give how much discount (ADR-019). Without orders.discount_override a discount may not
 * exceed config('pos.cashier_max_discount_percent') of its base — also for fixed-amount discounts,
 * compared as an equivalent percentage in integer arithmetic.
 */
final class DiscountPolicy
{
    public static function maxPercent(): int
    {
        return (int) config('pos.cashier_max_discount_percent');
    }

    public static function exceedsLimit(int $discountAmount, int $base): bool
    {
        if ($discountAmount <= 0) {
            return false;
        }
        if ($base <= 0) {
            return true;
        }

        return $discountAmount * 100 > $base * self::maxPercent();
    }

    public static function canOverride(User $user): bool
    {
        return $user->can('orders.discount_override');
    }
}
