<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** A web order was placed or changed; staff screens reload through the API. Ids only. */
class OnlineOrderChanged implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public readonly int $storeId, public readonly int $onlineOrderId) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("web.{$this->storeId}")];
    }

    public function broadcastAs(): string
    {
        return 'online_order.changed';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['store_id' => $this->storeId, 'online_order_id' => $this->onlineOrderId];
    }
}
