<?php

namespace App\Http\Requests\Orders;

use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /stores/{store}/orders (checkout). The Idempotency-Key header (one UUID per sale, reused on
 * retries) is required. Prices and totals are never read from the body; expected_total is the total
 * the app showed, only compared with the server's (ADR-020).
 */
class StoreOrderRequest extends FormRequest
{
    use SaleRules;

    public const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function authorize(): bool
    {
        return $this->user()?->can('orders.create') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->saleRules(),
            'customer_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'expected_total' => ['required', 'integer', 'min:0', 'max:'.Money::MAX],
            'discount_approval_token' => ['nullable', 'string', 'max:2000'],
            'payments' => ['present', 'array', 'max:5'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->saleMessages();
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->hasValidIdempotencyKey()) {
                $validator->errors()->add('idempotency_key', 'Send a UUID in the '.self::IDEMPOTENCY_HEADER.' header (one per sale, reused on retries).');
            }
        }];
    }

    public function idempotencyKey(): string
    {
        return strtolower((string) $this->header(self::IDEMPOTENCY_HEADER));
    }

    private function hasValidIdempotencyKey(): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $this->idempotencyKey()) === 1;
    }
}
