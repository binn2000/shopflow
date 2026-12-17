<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Events\OrderCompleted;
use App\Events\OrderReturned;
use App\Jobs\WarmDashboardCache;
use App\Reports\DashboardCache;
use Throwable;

/**
 * A sale, a cancellation or a return changes today's numbers: drop the cached dashboard right away (so the next
 * read is never stale) and rebuild it in the background (TASK-023/024, ADR-023).
 *
 * The cache is an optimisation and must never break a sale: this runs after the order is committed,
 * so any Redis/queue failure is reported and swallowed — the dashboard simply falls back to computing
 * itself and the TTL bounds the staleness.
 */
class RefreshDashboardCache
{
    public function handle(OrderCompleted|OrderCancelled|OrderReturned $event): void
    {
        $store = $event->order->store;

        try {
            DashboardCache::forget($store);
            WarmDashboardCache::dispatch($store->id);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
