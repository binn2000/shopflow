<?php

namespace App\Notifications;

use App\Support\Money;

/** A customer ordered on the public shop. Carries no personal data. */
class OnlineOrderNotification extends ShopflowNotification
{
    public function __construct(
        public readonly int $storeId,
        public readonly int $onlineOrderId,
        public readonly string $orderCode,
        public readonly string $storeName,
        public readonly int $total,
    ) {}

    public function kind(): string
    {
        return 'online_order';
    }

    public function title(): string
    {
        return __('New online order :code', ['code' => $this->orderCode]);
    }

    public function body(): string
    {
        return __(':store: :total, waiting to be handled in the admin panel.', ['store' => $this->storeName, 'total' => Money::format($this->total)]);
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'online_order_id' => $this->onlineOrderId];
    }
}
