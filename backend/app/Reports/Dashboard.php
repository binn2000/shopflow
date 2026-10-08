<?php

namespace App\Reports;

use App\Enums\PurchaseOrderStatus;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Store dashboard (ADR-022): today's sales, the last 7 days, today's best sellers and what needs attention.
 */
final class Dashboard
{
    /** @return array<string, mixed> */
    public static function build(Store $store): array
    {
        $today = ReportPeriod::lastDays(1);
        $week = ReportPeriod::lastDays(7);

        return [
            'date' => $today->from->toDateString(),
            'timezone' => ReportPeriod::timezone(),
            'today' => SalesReport::summary($store, $today),
            'last_7_days' => SalesReport::byDay($store, $week),
            'top_products_today' => SalesReport::topProducts($store, $today, 5),
            'stock' => StockReport::summary($store),
            'open_purchase_orders' => DB::table('purchase_orders')
                ->where('store_id', $store->id)
                ->whereIn('status', [PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value])
                ->count(),
        ];
    }
}
