<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use WeakMap;

/**
 * Creates a product AND its default variant (ADR-014).
 * `sku`, `barcode`, `price`, `cost_price` passed to the factory go to the default variant.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /** @var WeakMap<Product, array<string, mixed>>|null */
    private static ?WeakMap $pendingVariants = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => null,
            'vat_rate' => 10,
            'track_inventory' => true,
            'is_active' => true,
            // Default-variant fields (moved off the model in configure()).
            'sku' => strtoupper(fake()->unique()->bothify('SKU-#####')),
            'price' => fake()->numberBetween(5, 500) * 1000,
            'barcode' => null,
            'cost_price' => null,
        ];
    }

    public function configure(): static
    {
        self::$pendingVariants ??= new WeakMap;

        return $this
            ->afterMaking(function (Product $product) {
                $variant = [];
                foreach (Product::DEFAULT_VARIANT_FIELDS as $field) {
                    $variant[$field] = $product->getAttribute($field);
                    $product->offsetUnset($field);
                }
                self::$pendingVariants[$product] = $variant;
            })
            ->afterCreating(function (Product $product) {
                $data = self::$pendingVariants[$product] ?? [];
                $variant = new ProductVariant(['name' => ProductVariant::DEFAULT_NAME, ...$data]);
                $variant->company_id = $product->company_id;
                $variant->is_default = true;
                $product->variants()->save($variant);
            });
    }
}
