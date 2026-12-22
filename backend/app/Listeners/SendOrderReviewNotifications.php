<?php

namespace App\Listeners;

use App\Events\OrderCompleted;
use App\Notifications\OrderNeedsReviewNotification;
use App\Notifications\Recipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Tells the people who can review (orders.review) about a flagged offline sale. Ordinary sales notify nobody. */
class SendOrderReviewNotifications implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function shouldQueue(OrderCompleted $event): bool
    {
        return (bool) $event->order->needs_review;
    }

    public function handle(OrderCompleted $event): void
    {
        $order = $event->order->loadMissing('store');
        if (! $order->needs_review) {
            return;
        }

        Notification::send(
            Recipients::forStore($order->store, 'orders.review'),
            new OrderNeedsReviewNotification($order->store_id, $order->store->name, $order->id, (string) $order->code, $order->review_flags ?? []),
        );
    }

    public function failed(OrderCompleted $event, Throwable $e): void
    {
        Log::warning('Order-review notification failed', ['order_id' => $event->order->id, 'error' => $e->getMessage()]);
    }
}
