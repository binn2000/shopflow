<?php

namespace App\Reports;

use App\Models\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stock of one store right now (ADR-022). Only stock-tracked products count.
 * Value = quantity × current variant cost price; variants without a cost are listed as cost_missing
 * (counted at 0), so the value is never silently overstated.
 */
final class StockReport
{
    /** @return array<string, mixed> */
    public static function build(Store $store, int $lowStockLimit = 20): array
    {
        return [
            'summary' => self::summary($store),
            'low_stock' => self::lowStock($store, $lowStockLimit),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Store $store): array
    {
        $row = self::tracked($store)->selectRaw(
            'COUNT(*) AS variants_count, COALESCE(SUM(inventories.quantity), 0) AS units, '.
            'COALESCE(SUM(GREATEST(inventories.quantity, 0) * COALESCE(product_variants.cost_price, 0)), 0) AS value_at_cost, '.
            'COUNT(CASE WHEN inventories.quantity <= 0 THEN 1 END) AS out_of_stock_count, '.
            'COUNT(CASE WHEN inventories.low_stock_threshold IS NOT NULL AND inventories.quantity <= inventories.low_stock_threshold THEN 1 END) AS low_stock_count, '.
            'COUNT(CASE WHEN inventories.quantity > 0 AND product_variants.cost_price IS NULL THEN 1 END) AS cost_missing_count'
        )->first();

        return [
            'variants_count' => (int) $row->variants_count,
            'units' => (int) $row->units,
            'value_at_cost' => (int) $row->value_at_cost,
            'out_of_stock_count' => (int) $row->out_of_stock_count,
            'low_stock_count' => (int) $row->low_stock_count,
            'cost_missing_count' => (int) $row->cost_missing_count,
        ];
    }

    /**
     * Variants at or below their low-stock threshold, emptiest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function lowStock(Store $store, int $limit): array
    {
        return self::tracked($store)
            ->whereNotNull('inventories.low_stock_threshold')
            ->whereColumn('inventories.quantity', '<=', 'inventories.low_stock_threshold')
            ->orderBy('inventories.quantity')
            ->orderBy('product_variants.id')
            ->limit($limit)
            ->get([
                'product_variants.id AS product_variant_id', 'product_variants.sku', 'product_variants.name AS variant_name',
                'products.name AS product_name', 'inventories.quantity', 'inventories.low_stock_threshold',
            ])
            ->map(fn ($r) => [
                'product_variant_id' => (int) $r->product_variant_id,
                'product_name' => $r->product_name,
                'variant_name' => $r->variant_name,
                'sku' => $r->sku,
                'quantity' => (int) $r->quantity,
                'low_stock_threshold' => (int) $r->low_stock_threshold,
            ])
            ->values()
            ->all();
    }

    private static function tracked(Store $store): Builder
    {
        return DB::table('inventories')
            ->join('product_variants', 'product_variants.id', '=', 'inventories.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('inventories.store_id', $store->id)
            ->where('products.track_inventory', true)
            ->whereNull('product_variants.deleted_at')
            ->whereNull('products.deleted_at');
    }
}
