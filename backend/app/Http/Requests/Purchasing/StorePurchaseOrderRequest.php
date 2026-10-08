<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseOrderRequest extends FormRequest
{
    use PurchaseOrderRules;

    public function authorize(): bool
    {
        return $this->user()?->can('purchases.create') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->purchaseOrderRules(partial: false);
    }
}
