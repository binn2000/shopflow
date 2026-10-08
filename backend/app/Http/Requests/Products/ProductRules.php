<?php

namespace App\Http\Requests\Products;

use App\Rules\Barcode;
use App\Support\Money;
use Illuminate\Validation\Rule;

/**
 * Shared validation for products and variants. Lookups must belong to the same company.
 * SKUs are unique per company across all variants, including soft-deleted ones (ADR-014).
 */
trait ProductRules
{
    /**
     * @param  int|null  $ignoreVariantId  default variant being updated (its own SKU is allowed)
     * @return array<string, array<int, mixed>>
     */
    protected function productRules(int $companyId, ?int $ignoreVariantId, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $opt = $partial ? ['sometimes', 'nullable'] : ['nullable'];
        $lookup = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $companyId);

        return [
            'name' => [...$req, 'string', 'max:200'],
            'description' => [...$opt, 'string', 'max:5000'],
            'vat_rate' => ['sometimes', 'integer', Rule::in(config('pos.vat_rates'))],
            'category_id' => [...$opt, 'integer', $lookup('categories')],
            'brand_id' => [...$opt, 'integer', $lookup('brands')],
            'unit_id' => [...$opt, 'integer', $lookup('units')],
            'track_inventory' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            // Default-variant shortcut fields.
            ...$this->sellableRules($companyId, $ignoreVariantId, $partial),
        ];
    }

    /**
     * sku / barcode / price / cost_price — shared by the product shortcut and the variant endpoints.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function sellableRules(int $companyId, ?int $ignoreVariantId, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $opt = $partial ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'sku' => [
                ...$req, 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/',
                Rule::unique('product_variants', 'sku')->where('company_id', $companyId)->ignore($ignoreVariantId),
            ],
            'barcode' => [
                ...$opt, 'string', new Barcode,
                Rule::unique('product_variants', 'barcode')->where('company_id', $companyId)->ignore($ignoreVariantId),
            ],
            'price' => [...$req, 'integer', 'min:0', 'max:'.Money::MAX],
            'cost_price' => [...$opt, 'integer', 'min:0', 'max:'.Money::MAX],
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
