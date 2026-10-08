<?php

namespace App\Support;

/**
 * Canonical hashes of a sale request (ADR-020).
 *
 * - cart(): what a manager approves — variants, quantities and discounts. Any change to these after
 *   the approval invalidates it (the approval covers exactly the sale the manager saw).
 * - request(): the whole checkout body, to tell a retry of the same request from a different
 *   request reusing an idempotency key.
 */
final class SaleFingerprint
{
    /**
     * @param  list<array{product_variant_id: int, quantity: int, discount?: array{type: string, value: int}|null}>  $lines
     * @param  array{type: string, value: int}|null  $orderDiscount
     */
    public static function cart(array $lines, ?array $orderDiscount): string
    {
        $canonical = array_map(fn (array $l) => [
            (int) $l['product_variant_id'],
            (int) $l['quantity'],
            self::discount($l['discount'] ?? null),
        ], $lines);
        usort($canonical, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return hash('sha256', json_encode([$canonical, self::discount($orderDiscount)], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function request(array $data): string
    {
        return hash('sha256', json_encode(self::sortKeys($data), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array{type: string, value: int}|null  $discount
     * @return array{0: string, 1: int}|null
     */
    private static function discount(?array $discount): ?array
    {
        return $discount === null ? null : [(string) $discount['type'], (int) $discount['value']];
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sortKeys(...), $value);
    }
}
