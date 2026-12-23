<?php

namespace App\Notifications;

/** An offline sale synced with something a manager should check (ADR-035). */
class OrderNeedsReviewNotification extends ShopflowNotification
{
    /** @param  list<string>  $flags */
    public function __construct(
        public readonly int $storeId,
        public readonly string $storeName,
        public readonly int $orderId,
        public readonly string $orderCode,
        public readonly array $flags,
    ) {}

    public function kind(): string
    {
        return 'order_needs_review';
    }

    public function title(): string
    {
        return __('Order :code needs review', ['code' => $this->orderCode]);
    }

    public function body(): string
    {
        $labels = [
            'negative_stock' => 'stock below zero',
            'held_stock_taken' => 'took goods held for web orders',
            'price_changed' => 'price changed since',
            'item_unavailable' => 'item no longer on sale',
            'customer_unavailable' => 'customer no longer active',
            'customer_matched' => 'phone belongs to another customer name',
            'clock_ahead' => 'till clock ahead',
            'clock_skew_minor' => 'till clock off',
            'clock_skew_major' => 'till clock far off',
        ];

        return __('Offline sale :code at :store: :reasons.', [
            'code' => $this->orderCode,
            'store' => $this->storeName,
            'reasons' => implode(', ', array_map(fn (string $f) => __($labels[$f] ?? $f), $this->flags)),
        ]);
    }

    public function payload(): array
    {
        return ['store_id' => $this->storeId, 'order_id' => $this->orderId];
    }
}
