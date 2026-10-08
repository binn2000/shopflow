<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales of one store in a period (ADR-022).
 *
 * - Revenue = total of COMPLETED orders created in the period (VAT included, after discounts).
 * - Cancelled orders are not revenue; they are reported separately by their cancellation date.
 * - Net revenue = revenue − VAT. Cost = Σ quantity × cost price snapshot taken at sale time.
 * - Gross profit = net revenue − cost. Lines sold before a cost price existed count cost 0 and are
 *   listed as cost_missing_lines, so the profit is never silently overstated.
 */
final class SalesReport
{
    /**
     * @return array{period: array<string, mixed>, summary: array<string, mixed>, by_day: list<array<string, mixed>>, top_products: list<array<string, mixed>>, by_cashier: list<array<string, mixed>>, payments: list<array<string, mixed>>}
     */
    public static function build(Store $store, ReportPeriod $period, int $topLimit = 10): array
    {
        return [
            'period' => $period->toArray(),
            'summary' => self::summary($store, $period),
            'by_day' => self::byDay($store, $period),
            'top_products' => self::topProducts($store, $period, $topLimit),
            'by_cashier' => self::byCashier($store, $period),
            'payments' => self::payments($store, $period),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Store $store, ReportPeriod $period): array
    {
        $completed = self::completedOrders($store, $period);
        $row = (clone $completed)->selectRaw(
            'COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue, COALESCE(SUM(vat_total), 0) AS vat, '.
            'COALESCE(SUM(line_discount_total + order_discount), 0) AS discounts'
        )->first();

        $items = self::completedItems($store, $period)->selectRaw(
            'COALESCE(SUM(order_items.quantity), 0) AS units, '.
            'COALESCE(SUM(order_items.quantity * COALESCE(order_items.cost_price, 0)), 0) AS cost, '.
            'COUNT(CASE WHEN order_items.cost_price IS NULL THEN 1 END) AS cost_missing_lines'
        )->first();

        $cancelled = DB::table('orders')
            ->where('store_id', $store->id)
            ->where('status', OrderStatus::Cancelled)
            ->where('cancelled_at', '>=', $period->startUtc())
            ->where('cancelled_at', '<', $period->endExclusiveUtc())
            ->selectRaw('COUNT(*) AS count, COALESCE(SUM(total), 0) AS amount')
            ->first();

        $count = (int) $row->orders_count;
        $revenue = (int) $row->revenue;
        $vat = (int) $row->vat;
        $cost = (int) $items->cost;

        return [
            'orders_count' => $count,
            'units_sold' => (int) $items->units,
            'revenue' => $revenue,
            'vat' => $vat,
            'net_revenue' => $revenue - $vat,
            'discounts' => (int) $row->discounts,
            'average_order_value' => $count > 0 ? intdiv($revenue, $count) : 0,
            'cost' => $cost,
            'gross_profit' => $revenue - $vat - $cost,
            'cost_missing_lines' => (int) $items->cost_missing_lines,
            'cancelled_count' => (int) $cancelled->count,
            'cancelled_amount' => (int) $cancelled->amount,
        ];
    }

    /**
     * Revenue per local day; days without sales are included with zeros (chart-ready).
     *
     * @return list<array{date: string, orders_count: int, revenue: int, net_revenue: int}>
     */
    public static function byDay(Store $store, ReportPeriod $period): array
    {
        $tz = ReportPeriod::timezone();
        $buckets = [];
        foreach ($period->days() as $day) {
            $buckets[$day] = ['date' => $day, 'orders_count' => 0, 'revenue' => 0, 'net_revenue' => 0];
        }

        self::completedOrders($store, $period)
            ->get(['orders.created_at', 'orders.total', 'orders.vat_total'])
            ->each(function (object $order) use (&$buckets, $tz) {
                $day = CarbonImmutable::parse($order->created_at, 'UTC')->setTimezone($tz)->toDateString();
                $buckets[$day]['orders_count']++;
                $buckets[$day]['revenue'] += (int) $order->total;
                $buckets[$day]['net_revenue'] += (int) $order->total - (int) $order->vat_total;
            });

        return array_values($buckets);
    }

    /**
     * Best sellers by revenue, per variant (the snapshot name is used, so renamed products keep history).
     *
     * @return list<array<string, mixed>>
     */
    public static function topProducts(Store $store, ReportPeriod $period, int $limit = 10): array
    {
        return self::completedItems($store, $period)
            ->groupBy('order_items.product_variant_id')
            ->selectRaw(
                'order_items.product_variant_id AS product_variant_id, MAX(order_items.product_name) AS product_name, '.
                'MAX(order_items.variant_name) AS variant_name, MAX(order_items.sku) AS sku, '.
                'SUM(order_items.quantity) AS quantity, SUM(order_items.total) AS revenue, '.
                'SUM(order_items.total - order_items.vat - order_items.quantity * COALESCE(order_items.cost_price, 0)) AS gross_profit'
            )
            ->orderByDesc('revenue')
            ->orderBy('order_items.product_variant_id')
            ->limit($limit)
            ->get()
            ->map(fn (object $r) => [
                'product_variant_id' => (int) $r->product_variant_id,
                'product_name' => $r->product_name,
                'variant_name' => $r->variant_name,
                'sku' => $r->sku,
                'quantity' => (int) $r->quantity,
                'revenue' => (int) $r->revenue,
                'gross_profit' => (int) $r->gross_profit,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public static function byCashier(Store $store, ReportPeriod $period): array
    {
        return self::completedOrders($store, $period)
            ->join('users', 'users.id', '=', 'orders.cashier_id')
            ->groupBy('orders.cashier_id', 'users.name')
            ->selectRaw('orders.cashier_id AS cashier_id, users.name AS cashier_name, COUNT(*) AS orders_count, SUM(orders.total) AS revenue')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn (object $r) => [
                'cashier' => ['id' => (int) $r->cashier_id, 'name' => $r->cashier_name],
                'orders_count' => (int) $r->orders_count,
                'revenue' => (int) $r->revenue,
            ])
            ->values()
            ->all();
    }

    /**
     * Money received by method (cash shows the amount applied to orders, not the change given back).
     *
     * @return list<array{method: string, count: int, amount: int}>
     */
    public static function payments(Store $store, ReportPeriod $period): array
    {
        return DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.store_id', $store->id)
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('orders.created_at', '>=', $period->startUtc())
            ->where('orders.created_at', '<', $period->endExclusiveUtc())
            ->groupBy('payments.method')
            ->selectRaw('payments.method AS method, COUNT(*) AS count, SUM(payments.amount) AS amount')
            ->orderBy('payments.method')
            ->get()
            ->map(fn (object $r) => ['method' => $r->method, 'count' => (int) $r->count, 'amount' => (int) $r->amount])
            ->values()
            ->all();
    }

    private static function completedOrders(Store $store, ReportPeriod $period): Builder
    {
        return DB::table('orders')
            ->where('orders.store_id', $store->id)
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('orders.created_at', '>=', $period->startUtc())
            ->where('orders.created_at', '<', $period->endExclusiveUtc());
    }

    private static function completedItems(Store $store, ReportPeriod $period): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $store->id)
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('orders.created_at', '>=', $period->startUtc())
            ->where('orders.created_at', '<', $period->endExclusiveUtc());
    }
}
