<?php

namespace App\Notifications;

/** A delivery was received against a purchase order the user created. */
class GoodsReceivedNotification extends ShopflowNotification
{
    public function __construct(
        public readonly int $storeId,
        public readonly string $storeName,
        public readonly int $purchaseOrderId,
        public readonly string $purchaseOrderCode,
        public readonly string $receiptCode,
        public readonly string $status,
        public readonly string $receivedBy,
    ) {}

    public function kind(): string
    {
        return 'goods_received';
    }

    public function title(): string
    {
        return $this->status === 'received'
            ? "Purchase order {$this->purchaseOrderCode} fully received"
            : "Goods received for {$this->purchaseOrderCode}";
    }

    public function body(): string
    {
        $state = $this->status === 'received' ? 'The order is complete.' : 'More is still expected.';

        return "{$this->receivedBy} received {$this->receiptCode} at {$this->storeName}. {$state}";
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'purchase_order_id' => $this->purchaseOrderId];
    }
}
