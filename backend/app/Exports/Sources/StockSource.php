<?php

namespace App\Exports\Sources;

use App\Exports\ExportSource;
use App\Models\Store;
use App\Reports\ReportPeriod;
use Illuminate\Support\Facades\DB;

/** Stock-tracked variants of the store right now, valued at their current cost price. */
class StockSource implements ExportSource
{
    public function headers(): array
    {
        return ['sku', 'product', 'variant', 'quantity', 'low_stock_threshold', 'cost_price', 'value_at_cost'];
    }

    public function rows(Store $store, ?ReportPeriod $period): iterable
    {
        $query = DB::table('inventories')
            ->join('product_variants', 'product_variants.id', '=', 'inventories.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('inventories.store_id', $store->id)
            ->where('products.track_inventory', true)
            ->whereNull('product_variants.deleted_at')
            ->whereNull('products.deleted_at')
            ->select([
                'inventories.id AS id', 'product_variants.sku', 'products.name AS product', 'product_variants.name AS variant',
                'inventories.quantity', 'inventories.low_stock_threshold', 'product_variants.cost_price',
            ]);

        foreach ($query->lazyById(500, 'inventories.id', 'id') as $row) {
            yield [
                $row->sku,
                $row->product,
                $row->variant,
                (int) $row->quantity,
                $row->low_stock_threshold === null ? null : (int) $row->low_stock_threshold,
                $row->cost_price === null ? null : (int) $row->cost_price,
                (int) $row->quantity * (int) ($row->cost_price ?? 0),
            ];
        }
    }
}
