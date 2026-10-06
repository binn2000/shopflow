<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Variant mutations. Invariant: each product has exactly one active default variant.
 * The product row is locked so concurrent changes cannot leave 0 or 2 defaults.
 */
class ManageVariants
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Product $product, array $data): ProductVariant
    {
        return DB::transaction(function () use ($product, $data) {
            $this->lock($product);

            $variant = new ProductVariant(Arr::except($data, ['is_default']));
            $variant->company_id = $product->company_id;
            $variant->is_default = false;
            $product->variants()->save($variant);

            if (($data['is_default'] ?? false) === true) {
                $this->makeDefault($variant);
            }

            return $variant;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ProductVariant $variant, array $data): ProductVariant
    {
        return DB::transaction(function () use ($variant, $data) {
            $this->lock($variant->product);
            $variant->refresh();

            if (array_key_exists('is_default', $data) && $data['is_default'] === false && $variant->is_default) {
                throw ValidationException::withMessages([
                    'is_default' => 'A product needs a default variant. Mark another variant as default instead.',
                ]);
            }

            $variant->fill(Arr::except($data, ['is_default']));

            $becomesDefault = ($data['is_default'] ?? false) === true;
            if (! $variant->is_active && ($variant->is_default || $becomesDefault)) {
                throw ValidationException::withMessages([
                    'is_active' => 'The default variant must stay active.',
                ]);
            }

            $variant->save();

            if ($becomesDefault && ! $variant->is_default) {
                $this->makeDefault($variant);
            }

            return $variant;
        });
    }

    public function delete(ProductVariant $variant): void
    {
        DB::transaction(function () use ($variant) {
            $this->lock($variant->product);
            $variant->refresh();

            if ($variant->is_default) {
                throw new ConflictHttpException('The default variant cannot be deleted. Mark another variant as default first.');
            }

            $variant->delete();
        });
    }

    private function makeDefault(ProductVariant $variant): void
    {
        ProductVariant::query()
            ->where('product_id', $variant->product_id)
            ->whereKeyNot($variant->id)
            ->update(['is_default' => false]);

        $variant->forceFill(['is_default' => true, 'is_active' => true])->save();
    }

    private function lock(Product $product): void
    {
        Product::query()->withTrashed()->whereKey($product->id)->lockForUpdate()->first();
    }
}
