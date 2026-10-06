<?php

namespace App\Http\Requests\Products;

use App\Support\Money;
use Illuminate\Validation\Rule;

/**
 * Shared validation for product create/update. Lookups must belong to the same company.
 */
trait ProductRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function productRules(int $companyId, ?int $ignoreId, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $opt = $partial ? ['sometimes', 'nullable'] : ['nullable'];
        $lookup = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $companyId);

        return [
            'name' => [...$req, 'string', 'max:200'],
            'sku' => [
                ...$req, 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/',
                Rule::unique('products', 'sku')->where('company_id', $companyId)->ignore($ignoreId),
            ],
            'description' => [...$opt, 'string', 'max:5000'],
            'price' => [...$req, 'integer', 'min:0', 'max:'.Money::MAX],
            'cost_price' => [...$opt, 'integer', 'min:0', 'max:'.Money::MAX],
            'category_id' => [...$opt, 'integer', $lookup('categories')],
            'brand_id' => [...$opt, 'integer', $lookup('brands')],
            'unit_id' => [...$opt, 'integer', $lookup('units')],
            'track_inventory' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.regex' => 'The SKU may only contain letters, numbers, dots, dashes and underscores.',
            'price.integer' => 'The price must be a whole number of VND.',
            'cost_price.integer' => 'The cost price must be a whole number of VND.',
        ];
    }
}
