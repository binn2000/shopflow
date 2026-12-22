<?php

namespace App\Http\Requests\Orders;

use App\Actions\Orders\OfflineSale;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Carbon\CarbonImmutable;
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
            // A customer the till could not save yet (ADR-035); the phone number identifies them.
            'new_customer' => ['sometimes', 'array:name,phone', 'prohibits:customer_id'],
            'new_customer.name' => ['required_with:new_customer', 'string', 'max:120'],
            'new_customer.phone' => ['required_with:new_customer', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
            'expected_total' => ['required', 'integer', 'min:0', 'max:'.Money::MAX],
            'discount_approval_token' => ['nullable', 'string', 'max:2000'],
            // Offline sale (ADR-035): the till's clock and the price and VAT the customer was shown.
            'offline' => ['sometimes', 'boolean'],
            'sold_at' => ['required_if_accepted:offline', 'nullable', 'date'],
            'sent_at' => ['required_if_accepted:offline', 'nullable', 'date'],
            'lines.*.unit_price' => ['required_if_accepted:offline', 'nullable', 'integer', 'min:0', 'max:'.Money::MAX],
            'lines.*.vat_rate' => ['required_if_accepted:offline', 'nullable', 'integer', Rule::in(config('pos.vat_rates'))],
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
            if ($this->boolean('offline') && $this->has('sold_at') && ! $validator->errors()->has('sold_at')) {
                $soldAt = CarbonImmutable::parse((string) $this->input('sold_at'));
                if ($soldAt->lessThan(now()->subDays((int) config('pos.offline_max_age_days')))) {
                    $validator->errors()->add('sold_at', 'This sale is too old to be accepted.');
                }
            }
            if (! $this->hasValidIdempotencyKey()) {
                $validator->errors()->add('idempotency_key', 'Send a UUID in the '.self::IDEMPOTENCY_HEADER.' header (one per sale, reused on retries).');
            }
        }];
    }

    /** The offline part of the body, or null for a normal online sale. */
    public function offlineSale(): ?OfflineSale
    {
        if (! $this->boolean('offline')) {
            return null;
        }
        $items = [];
        foreach ((array) $this->input('lines') as $line) {
            $items[(int) $line['product_variant_id']] = ['unit_price' => (int) $line['unit_price'], 'vat_rate' => (int) $line['vat_rate']];
        }

        return new OfflineSale(CarbonImmutable::parse((string) $this->input('sold_at')), CarbonImmutable::parse((string) $this->input('sent_at')), $items);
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
