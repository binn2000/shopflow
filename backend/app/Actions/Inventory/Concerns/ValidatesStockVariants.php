<?php

namespace App\Actions\Inventory\Concerns;

use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Validation\ValidationException;

trait ValidatesStockVariants
{
    /**
     * Variants must belong to the store's company, not be deleted, and be stock-tracked.
     * Errors are keyed like the request: items.{index}.product_variant_id.
     *
     * @param  list<int>  $variantIds
     *
     * @throws ValidationException
     */
    protected function assertTrackedCompanyVariants(Store $store, array $variantIds): void
    {
        $valid = ProductVariant::query()
            ->whereIn('id', $variantIds)
            ->where('company_id', $store->company_id)
            ->whereHas('product', fn ($q) => $q->where('track_inventory', true))
            ->pluck('id')
            ->all();

        $errors = [];
        foreach ($variantIds as $index => $id) {
            if (! in_array($id, $valid, true)) {
                $errors["items.{$index}.product_variant_id"] = 'This variant does not exist or its stock is not tracked.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
