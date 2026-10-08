<?php

namespace App\Http\Requests\Orders;

use App\Pricing\Discount;
use App\Support\Money;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The sale being rung up (lines + discounts), shared by checkout and the discount approval request
 * so both describe — and fingerprint — the cart the same way (ADR-019/020).
 */
trait SaleRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function saleRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_variant_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.discount' => ['nullable', 'array:type,value'],
            ...$this->discountRules('lines.*.discount'),
            'order_discount' => ['nullable', 'array:type,value'],
            ...$this->discountRules('order_discount'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function saleMessages(): array
    {
        return ['lines.*.product_variant_id.distinct' => 'Each variant can appear only once per sale.'];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function discountRules(string $prefix): array
    {
        return [
            "{$prefix}.type" => ["required_with:{$prefix}", Rule::in([Discount::PERCENT, Discount::AMOUNT])],
            "{$prefix}.value" => [
                "required_with:{$prefix}", 'integer', 'min:1', 'max:'.Money::MAX,
                function (string $attribute, mixed $value, Closure $fail) {
                    $type = $this->input(substr($attribute, 0, -strlen('.value')).'.type');
                    if ($type === Discount::PERCENT && is_numeric($value) && (int) $value > 100) {
                        $fail('A percentage discount must be between 1 and 100.');
                    }
                },
            ],
        ];
    }
}
