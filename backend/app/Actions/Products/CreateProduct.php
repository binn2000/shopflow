<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates a product together with its default variant (ADR-014) in one transaction.
 */
class CreateProduct
{
    /**
     * @param  array<string, mixed>  $data  validated product fields + sku/price/cost_price
     */
    public function execute(int $companyId, array $data): Product
    {
        return DB::transaction(function () use ($companyId, $data) {
            $product = new Product(Arr::only($data, Product::PRODUCT_FIELDS));
            $product->company_id = $companyId;
            $product->save();

            $variant = new ProductVariant([
                'name' => ProductVariant::DEFAULT_NAME,
                ...Arr::only($data, Product::DEFAULT_VARIANT_FIELDS),
            ]);
            $variant->company_id = $companyId;
            $variant->is_default = true;
            $product->variants()->save($variant);

            // Reload DB defaults (track_inventory, is_active) for the response.
            return $product->refresh();
        });
    }
}
