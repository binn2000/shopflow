<?php

namespace App\Notifications;

use App\Support\Money;

/** A paid web order has waited longer than the hold time: hand it over, or cancel and refund it. */
class OnlineOrderOverdueNotification extends ShopflowNotification
{
    public function __construct(
        public readonly int $storeId,
        public readonly int $onlineOrderId,
        public readonly string $code,
        public readonly string $storeName,
        public readonly int $amount,
    ) {}

    public function kind(): string
    {
        return 'online_order_overdue';
    }

    public function title(): string
    {
        return __('Paid web order :code is overdue', ['code' => $this->code]);
    }

    public function body(): string
    {
        return __(':store: :total paid. Hand it over, or cancel and refund it.', ['store' => $this->storeName, 'total' => Money::format($this->amount)]);
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'online_order_id' => $this->onlineOrderId];
    }
}
