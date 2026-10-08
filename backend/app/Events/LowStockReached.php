<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A stock decrease took a variant down to (or below) its low-stock threshold. Fired once per crossing —
 * only when the quantity was above the threshold before — so a variant that stays low is not repeated.
 * Dispatched by InventoryService after the stock transaction commits (ADR-024).
 */
class LowStockReached implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $storeId,
        public readonly int $variantId,
        public readonly string $sku,
        public readonly string $label,
        public readonly int $quantity,
        public readonly int $threshold,
    ) {}
}
