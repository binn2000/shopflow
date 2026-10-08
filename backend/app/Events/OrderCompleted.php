<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A sale was committed (stock taken, payments recorded). Dispatched only after the checkout
 * transaction commits. Refreshes the dashboard cache (RefreshDashboardCache) and is broadcast to the
 * store's private channel for live dashboards (ADR-024).
 */
class OrderCompleted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Order $order) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("store.{$this->order->store_id}")];
    }

    public function broadcastAs(): string
    {
        return 'order.completed';
    }

    /**
     * Just enough for a live refresh; the app reloads the data through the API.
     *
     * @return array<string, int|string|null>
     */
    public function broadcastWith(): array
    {
        return [
            'store_id' => $this->order->store_id,
            'order_id' => $this->order->id,
            'code' => $this->order->code,
            'total' => $this->order->total,
        ];
    }
}
