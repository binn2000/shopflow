<?php

namespace App\Jobs;

use App\Models\Store;
use App\Reports\DashboardCache;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rebuilds a store's dashboard cache in the background after a sale or a cancellation, so the next
 * dashboard request is served from the cache instead of paying for the aggregates (TASK-024, ADR-023).
 *
 * Job registry (docs/architecture.md): queue `default`, tries 3, backoff 5 / 30 / 120 s, timeout 30 s.
 * Idempotent: it only overwrites a cache entry with freshly computed data, so a retry or a duplicate
 * run is harmless. Unique per store for 30 s, so a burst of sales queues one warm-up, not hundreds.
 * Failure is not critical: the dashboard is then computed on demand by DashboardCache::get().
 */
class WarmDashboardCache implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $uniqueFor = 30;

    public function __construct(public readonly int $storeId)
    {
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function uniqueId(): string
    {
        return (string) $this->storeId;
    }

    public function handle(): void
    {
        $store = Store::query()->find($this->storeId);
        if ($store !== null) {
            DashboardCache::warm($store);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Dashboard cache warm-up failed', [
            'store_id' => $this->storeId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
