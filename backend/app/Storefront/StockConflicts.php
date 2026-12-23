<?php

namespace App\Storefront;

use App\Models\Inventory;
use App\Models\StockConflict;
use App\Models\Store;

/** Finds goods that are promised to web buyers (or sold) but are not on the shelf. */
class StockConflicts
{
    public function __construct(private readonly Reservations $reservations) {}

    /** Units missing now: held for web orders minus on hand, so an oversold (negative) shelf counts too. */
    public function shortage(int $storeId, int $variantId): int
    {
        $onHand = (int) Inventory::query()->where('store_id', $storeId)->where('product_variant_id', $variantId)->value('quantity');

        return max(0, ($this->reservations->held($storeId, [$variantId])[$variantId] ?? 0) - $onHand);
    }

    /**
     * Records a conflict for every listed variant that is short. Call inside the transaction that caused it.
     *
     * @param  list<int>  $variantIds
     * @return list<StockConflict>
     */
    public function detect(Store $store, array $variantIds, string $type, ?int $orderId = null, ?int $onlineOrderId = null): array
    {
        $found = [];
        foreach (array_unique($variantIds) as $variantId) {
            $shortage = $this->shortage($store->id, $variantId);
            if ($shortage === 0) {
                continue;
            }
            $conflict = new StockConflict;
            $conflict->forceFill([
                'company_id' => $store->company_id,
                'store_id' => $store->id,
                'product_variant_id' => $variantId,
                'order_id' => $orderId,
                'online_order_id' => $onlineOrderId,
                'type' => $type,
                'shortage' => $shortage,
            ])->save();
            $found[] = $conflict;
        }

        return $found;
    }
}
