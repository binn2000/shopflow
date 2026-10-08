<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->company(),
            'contact_name' => fake()->name(),
            'phone' => '02'.fake()->numerify('#########'),
            'email' => fake()->unique()->companyEmail(),
            'tax_code' => fake()->numerify('##########'),
            'address' => null,
            'note' => null,
            'is_active' => true,
        ];
    }
}
