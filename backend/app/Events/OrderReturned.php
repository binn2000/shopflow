<?php

namespace App\Events;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Part of a sale was returned and refunded (ADR-027/029). Dispatched after the return commits: the cached
 * dashboard is dropped (RefreshDashboardCache) and live dashboards reload through the store channel.
 */
class OrderReturned implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public readonly Order $order;

    public function __construct(public readonly OrderReturn $orderReturn)
    {
        $this->order = $orderReturn->order;
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("store.{$this->order->store_id}")];
    }

    public function broadcastAs(): string
    {
        return 'order.returned';
    }

    /** @return array<string, int|string|null> */
    public function broadcastWith(): array
    {
        return [
            'store_id' => $this->order->store_id,
            'order_id' => $this->order->id,
            'return_id' => $this->orderReturn->id,
            'refund_amount' => $this->orderReturn->refund_amount,
        ];
    }
}
