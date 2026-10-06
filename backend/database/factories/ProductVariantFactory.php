<?php

namespace Database\Factories;

use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Non-default variant. Use ->for($product) — company_id is copied from the product.
 *
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()),
            'sku' => strtoupper(fake()->unique()->bothify('VAR-#####')),
            'price' => fake()->numberBetween(5, 500) * 1000,
            'cost_price' => null,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ProductVariant $variant) {
            $variant->company_id ??= $variant->product?->company_id;
        });
    }
}
