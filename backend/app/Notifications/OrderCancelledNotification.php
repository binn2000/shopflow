<?php

namespace App\Notifications;

use App\Support\Money;

/** A sale was cancelled by someone else (stock returned, payments refunded). */
class OrderCancelledNotification extends ShopflowNotification
{
    public function __construct(
        public readonly int $storeId,
        public readonly string $storeName,
        public readonly int $orderId,
        public readonly string $orderCode,
        public readonly int $total,
        public readonly string $cancelledBy,
        public readonly ?string $reason,
    ) {}

    public function kind(): string
    {
        return 'order_cancelled';
    }

    public function title(): string
    {
        return __('Order :code cancelled', ['code' => $this->orderCode]);
    }

    public function body(): string
    {
        $reason = $this->reason !== null && $this->reason !== '' ? ' '.__('Reason: :reason', ['reason' => $this->reason]) : '';

        return __(':user cancelled :code (:amount) at :store.', [
            'user' => $this->cancelledBy, 'code' => $this->orderCode, 'amount' => $this->amount(), 'store' => $this->storeName,
        ]).$reason;
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'order_id' => $this->orderId];
    }

    private function amount(): string
    {
        return Money::format($this->total);
    }
}
