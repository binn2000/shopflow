<?php

namespace App\Http\Requests\Products;

use App\Models\Product;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateProductRequest extends FormRequest
{
    use ProductRules;

    /**
     * Returns the policy Response (not bool) so a foreign product stays a 404.
     */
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

        return $this->productRules($product->company_id, $product->defaultVariant?->id, partial: true);
    }
}
