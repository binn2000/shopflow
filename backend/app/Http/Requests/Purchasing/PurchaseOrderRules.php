<?php

namespace App\Http\Requests\Purchasing;

use App\Support\Money;

trait PurchaseOrderRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function purchaseOrderRules(bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'supplier_id' => [...$req, 'integer'],
            'expected_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'items' => [...$req, 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:'.Money::MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.*.product_variant_id.distinct' => 'Each variant can appear only once per purchase order.'];
    }
}
