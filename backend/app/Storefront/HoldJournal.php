<?php

namespace App\Storefront;

use App\Models\OnlineOrder;
use App\Models\StockHoldEvent;
use App\Models\User;
use DateTimeInterface;

/**
 * Writes what happens to held goods. Call inside the transaction that changes the order. The unique index on
 * (order, variant, closing) is the backstop: an order line cannot be released or sold twice.
 */
class HoldJournal
{
    public function held(OnlineOrder $order): void
    {
        $this->write($order, 'held', 'placed');
    }

    public function released(OnlineOrder $order, string $reason, ?User $user, ?DateTimeInterface $at = null): void
    {
        $this->write($order, 'released', $reason, $user, at: $at);
    }

    public function sold(OnlineOrder $order, User $user, int $saleId): void
    {
        $this->write($order, 'sold', 'completed', $user, $saleId);
    }

    private function write(OnlineOrder $order, string $type, string $reason, ?User $user = null, ?int $saleId = null, ?DateTimeInterface $at = null): void
    {
        foreach ($order->items()->get() as $item) {
            (new StockHoldEvent)->forceFill([
                'company_id' => $order->company_id,
                'store_id' => $order->store_id,
                'online_order_id' => $order->id,
                'product_variant_id' => $item->product_variant_id,
                'type' => $type,
                'closing' => $type !== 'held',
                'quantity' => $item->quantity,
                'reason' => $reason,
                'user_id' => $user?->id,
                'order_id' => $saleId,
                'effective_at' => $at ?? now(),
            ])->save();
        }
    }
}
