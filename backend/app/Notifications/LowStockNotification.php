<?php

namespace App\Notifications;

/** A variant reached its low-stock threshold. Emailed as well: it needs action. */
class LowStockNotification extends ShopflowNotification
{
    protected bool $mailed = true;

    public function __construct(
        public readonly int $storeId,
        public readonly string $storeName,
        public readonly int $variantId,
        public readonly string $sku,
        public readonly string $label,
        public readonly int $quantity,
        public readonly int $threshold,
    ) {}

    public function kind(): string
    {
        return 'low_stock';
    }

    public function title(): string
    {
        return "Low stock: {$this->label}";
    }

    public function body(): string
    {
        return "{$this->label} ({$this->sku}) is down to {$this->quantity} at {$this->storeName} (threshold {$this->threshold}).";
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'product_variant_id' => $this->variantId, 'sku' => $this->sku];
    }
}
