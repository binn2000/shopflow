<?php

namespace App\Reports;

use App\Enums\PurchaseOrderStatus;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Purchasing of one store (ADR-022).
 *
 * - Received = goods receipts dated in the period (what actually entered stock).
 * - Outstanding = what is still expected on open orders now (ordered or partially received); this is
 *   a current snapshot, not limited to the period.
 */
final class PurchaseReport
{
    /** @return array<string, mixed> */
    public static function build(Store $store, ReportPeriod $period): array
    {
        return [
            'period' => $period->toArray(),
            'summary' => self::summary($store, $period),
            'by_supplier' => self::bySupplier($store, $period),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Store $store, ReportPeriod $period): array
    {
        $received = DB::table('goods_receipts')
            ->where('store_id', $store->id)
            ->where('created_at', '>=', $period->startUtc())
            ->where('created_at', '<', $period->endExclusiveUtc())
            ->selectRaw('COUNT(*) AS receipts_count, COALESCE(SUM(total), 0) AS received_total')
            ->first();

        $open = DB::table('purchase_orders')
            ->where('store_id', $store->id)
            ->whereIn('status', [PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->selectRaw('COUNT(*) AS count')
            ->first();

        $outstanding = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.store_id', $store->id)
            ->whereIn('purchase_orders.status', [PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->selectRaw('COALESCE(SUM((purchase_order_items.quantity_ordered - purchase_order_items.quantity_received) * purchase_order_items.unit_cost), 0) AS amount')
            ->first();

        return [
            'receipts_count' => (int) $received->receipts_count,
            'received_total' => (int) $received->received_total,
            'open_orders_count' => (int) $open->count,
            'outstanding_amount' => (int) $outstanding->amount,
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function bySupplier(Store $store, ReportPeriod $period): array
    {
        return DB::table('goods_receipts')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'goods_receipts.purchase_order_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->where('goods_receipts.store_id', $store->id)
            ->where('goods_receipts.created_at', '>=', $period->startUtc())
            ->where('goods_receipts.created_at', '<', $period->endExclusiveUtc())
            ->groupBy('suppliers.id', 'suppliers.name')
            ->selectRaw('suppliers.id AS supplier_id, suppliers.name AS supplier_name, COUNT(goods_receipts.id) AS receipts_count, SUM(goods_receipts.total) AS total')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => [
                'supplier' => ['id' => (int) $r->supplier_id, 'name' => $r->supplier_name],
                'receipts_count' => (int) $r->receipts_count,
                'total' => (int) $r->total,
            ])
            ->values()
            ->all();
    }
}
