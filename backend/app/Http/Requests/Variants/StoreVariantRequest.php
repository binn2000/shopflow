<?php

namespace App\Http\Requests\Variants;

use App\Http\Requests\Products\ProductRules;
use App\Models\Product;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Managing variants = editing the product → products.update on the parent product.
 */
class StoreVariantRequest extends FormRequest
{
    use ProductRules;

    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('product'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:120'],
            ...$this->sellableRules($product->company_id, null, partial: false),
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
