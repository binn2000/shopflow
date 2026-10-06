<?php

namespace App\Http\Requests\Products;

use App\Models\Product;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    use ProductRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->productRules(CompanyContext::id($this), null, partial: false);
    }
}
