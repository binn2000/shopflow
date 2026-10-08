<?php

namespace App\Reports;

use App\Models\Store;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cached store dashboard (TASK-023, ADR-023).
 *
 * Cache registry (docs/architecture.md): key `dashboard:v1:store:{id}:{Y-m-d}`, TTL 60 s.
 * - The date is the store's local day, so a new day never serves yesterday's "today".
 * - Invalidated when an order is completed or cancelled (RefreshDashboardCache listener).
 * - Stock changes made by adjustments, transfers and goods receipts do not fire events; they show up
 *   within the TTL, which bounds how stale the stock figures can be.
 * Only the dashboard is cached: date-range reports have too many key variants to be worth it.
 */
final class DashboardCache
{
    public const TTL_SECONDS = 60;

    /**
     * The cached dashboard, computed (and stored) on a miss. The cache is only an optimisation: if the
     * cache store is unreachable the error is reported and the dashboard is computed directly.
     *
     * @return array<string, mixed>
     */
    public static function get(Store $store): array
    {
        $key = self::key($store);

        try {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable $e) {
            report($e);

            return Dashboard::build($store);
        }

        $dashboard = Dashboard::build($store);
        try {
            Cache::put($key, $dashboard, self::TTL_SECONDS);
        } catch (Throwable $e) {
            report($e);
        }

        return $dashboard;
    }

    /** Rebuilds and stores the dashboard (used by the queued warm-up job). */
    public static function warm(Store $store): void
    {
        Cache::put(self::key($store), Dashboard::build($store), self::TTL_SECONDS);
    }

    public static function forget(Store $store): void
    {
        Cache::forget(self::key($store));
    }

    public static function key(Store $store): string
    {
        return "dashboard:v1:store:{$store->id}:".ReportPeriod::today()->toDateString();
    }
}
