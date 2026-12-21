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
        return __('Low stock: :label', ['label' => $this->label]);
    }

    public function body(): string
    {
        return __(':label (:sku) is down to :quantity at :store (threshold :threshold).', [
            'label' => $this->label, 'sku' => $this->sku, 'quantity' => $this->quantity,
            'store' => $this->storeName, 'threshold' => $this->threshold,
        ]);
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'product_variant_id' => $this->variantId, 'sku' => $this->sku];
    }
}
