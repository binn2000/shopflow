<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->city().' Store',
            'code' => strtoupper(fake()->unique()->bothify('ST-###??')),
            'address' => fake()->streetAddress(),
            'phone' => fake()->numerify('09########'),
            'is_active' => true,
        ];
    }
}
