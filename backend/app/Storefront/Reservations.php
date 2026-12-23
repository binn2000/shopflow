<?php

namespace App\Storefront;

use App\Models\OnlineOrder;
use Illuminate\Support\Facades\DB;

/**
 * Goods promised to waiting web orders. Computed from the orders themselves, never stored, so an order that
 * expires stops holding stock without anything having to run.
 */
class Reservations
{
    /**
     * @param  list<int>  $variantIds
     * @return array<int, int> variant id => quantity held (absent = nothing held)
     */
    public function held(int $storeId, array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $query = OnlineOrder::query()
            ->holdingStock()
            ->where('online_orders.store_id', $storeId)
            ->join('online_order_items', 'online_order_items.online_order_id', '=', 'online_orders.id')
            ->whereIn('online_order_items.product_variant_id', $variantIds)
            ->toBase()
            ->select(['online_order_items.product_variant_id', 'online_order_items.quantity']);

        // Inside a sale: a locking read sees orders committed after this transaction's snapshot was taken.
        if (DB::transactionLevel() > 0) {
            $query->sharedLock();
        }

        return $query->get()
            ->groupBy('product_variant_id')
            ->map(fn ($rows) => (int) $rows->sum('quantity'))
            ->all();
    }
}
