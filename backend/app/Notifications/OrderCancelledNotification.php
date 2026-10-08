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
        return "Order {$this->orderCode} cancelled";
    }

    public function body(): string
    {
        $reason = $this->reason !== null && $this->reason !== '' ? " Reason: {$this->reason}" : '';

        return "{$this->cancelledBy} cancelled {$this->orderCode} ({$this->amount()}) at {$this->storeName}.{$reason}";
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
