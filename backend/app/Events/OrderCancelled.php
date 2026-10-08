<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A sale was cancelled (stock returned, payments refunded); dispatched after commit. */
class OrderCancelled implements ShouldBroadcast, ShouldDispatchAfterCommit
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
        return 'order.cancelled';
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
