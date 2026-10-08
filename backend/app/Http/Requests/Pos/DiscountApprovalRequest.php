<?php

namespace App\Http\Requests\Pos;

use App\Http\Requests\Orders\SaleRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Manager credentials + the exact sale being approved (ADR-020): store, the sale's idempotency key
 * and the cart (lines + discounts). The token is only valid for that sale.
 */
class DiscountApprovalRequest extends FormRequest
{
    use SaleRules;

    public function authorize(): bool
    {
        return $this->user()?->can('orders.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sale_key'))) {
            $this->merge(['sale_key' => strtolower($this->input('sale_key'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'store_id' => ['required', 'integer'],
            'sale_key' => ['required', 'uuid'],
            ...$this->saleRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->saleMessages();
    }
}
