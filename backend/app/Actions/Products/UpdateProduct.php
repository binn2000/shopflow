<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Updates product fields; sku/price/cost_price (if present) update the default variant.
 */
class UpdateProduct
{
    /**
     * @param  array<string, mixed>  $data  validated (partial) input
     */
    public function execute(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $product->update(Arr::only($data, Product::PRODUCT_FIELDS));

            $variantData = Arr::only($data, Product::DEFAULT_VARIANT_FIELDS);
            if ($variantData !== []) {
                ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->where('is_default', true)
                    ->lockForUpdate()
                    ->firstOrFail()
                    ->update($variantData);
            }

            return $product;
        });
    }
}
