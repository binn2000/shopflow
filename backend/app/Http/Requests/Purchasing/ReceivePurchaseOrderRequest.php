<?php

namespace App\Http\Requests\Purchasing;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

/** Lines delivered this time; unit_cost defaults to the price on the order (invoice may differ). */
class ReceivePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchases.receive') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.Money::MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.*.product_variant_id.distinct' => 'Each variant can appear only once per receipt.'];
    }
}
