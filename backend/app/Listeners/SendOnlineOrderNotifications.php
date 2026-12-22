<?php

namespace App\Listeners;

use App\Events\OnlineOrderPlaced;
use App\Notifications\OnlineOrderNotification;
use App\Notifications\Recipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Tells the store's managers (orders.review) that a web order is waiting. */
class SendOnlineOrderNotifications implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(OnlineOrderPlaced $event): void
    {
        $order = $event->order->loadMissing('store');

        Notification::send(
            Recipients::forStore($order->store, 'orders.review'),
            new OnlineOrderNotification($order->store_id, $order->id, (string) $order->code, $order->store->name, $order->total),
        );
    }

    public function failed(OnlineOrderPlaced $event, Throwable $e): void
    {
        Log::warning('Online-order notification failed', ['online_order_id' => $event->order->id, 'error' => $e->getMessage()]);
    }
}
