<?php

namespace App\Actions\Purchasing\Concerns;

use App\Actions\Inventory\Concerns\ValidatesStockVariants;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use Illuminate\Validation\ValidationException;

trait BuildsPurchaseLines
{
    use ValidatesStockVariants;

    /** Active, non-deleted supplier of the store's company. */
    protected function assertSupplier(Store $store, Supplier $supplier): void
    {
        if ($supplier->company_id !== $store->company_id || ! $supplier->is_active || $supplier->trashed()) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier of this company.']);
        }
    }

    /**
     * Replaces the order's lines and recomputes its total. Variants must be stock-tracked variants of
     * the company (same rule as stock documents).
     *
     * @param  list<array{product_variant_id: int, quantity: int, unit_cost: int}>  $items
     *
     * @throws ValidationException
     */
    protected function replaceLines(PurchaseOrder $order, Store $store, array $items): void
    {
        $this->assertTrackedCompanyVariants($store, array_map(fn (array $i) => (int) $i['product_variant_id'], $items));

        $order->items()->delete();
        $total = 0;
        foreach ($items as $item) {
            $order->items()->forceCreate([
                'product_variant_id' => (int) $item['product_variant_id'],
                'quantity_ordered' => (int) $item['quantity'],
                'unit_cost' => (int) $item['unit_cost'],
            ]);
            $total += (int) $item['quantity'] * (int) $item['unit_cost'];
        }
        $order->forceFill(['total' => $total])->save();
    }
}
