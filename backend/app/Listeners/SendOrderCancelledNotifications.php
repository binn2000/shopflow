<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\Recipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Tells the other managers (orders.cancel) of the store; the person who cancelled is not notified. */
class SendOrderCancelledNotifications implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(OrderCancelled $event): void
    {
        $order = $event->order->loadMissing(['store', 'canceller']);

        Notification::send(
            Recipients::forStore($order->store, 'orders.cancel', exceptUserId: $order->cancelled_by),
            new OrderCancelledNotification(
                $order->store_id, $order->store->name, $order->id, (string) $order->code, $order->total,
                $order->canceller->name ?? 'Someone', $order->cancel_reason,
            ),
        );
    }

    public function failed(OrderCancelled $event, Throwable $e): void
    {
        Log::warning('Order-cancelled notification failed', ['order_id' => $event->order->id, 'error' => $e->getMessage()]);
    }
}
