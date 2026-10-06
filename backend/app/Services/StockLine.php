<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * One line of a stock movement: a variant and a positive quantity (direction comes from the type).
 */
final class StockLine
{
    public function __construct(public readonly int $variantId, public readonly int $quantity)
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Stock line quantity must be a positive integer.');
        }
    }
}
