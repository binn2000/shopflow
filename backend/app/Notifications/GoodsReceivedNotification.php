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
            ? __('Purchase order :code fully received', ['code' => $this->purchaseOrderCode])
            : __('Goods received for :code', ['code' => $this->purchaseOrderCode]);
    }

    public function body(): string
    {
        $state = $this->status === 'received' ? __('The order is complete.') : __('More is still expected.');

        return __(':user received :receipt at :store.', [
            'user' => $this->receivedBy, 'receipt' => $this->receiptCode, 'store' => $this->storeName,
        ]).' '.$state;
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'purchase_order_id' => $this->purchaseOrderId];
    }
}
