<?php

namespace App\Http\Requests\Inventory;

use App\Enums\StockAdjustmentReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Each item: product_variant_id + exactly one of quantity_change (±, not 0) or counted_quantity (≥ 0).
 * Company / tracking checks happen in CreateStockAdjustment (they need the store).
 */
class StoreStockAdjustmentRequest extends FormRequest
{
    public const MAX_ITEMS = 200;

    public const MAX_QUANTITY = 1_000_000;

    public function authorize(): bool
    {
        return $this->user()?->can('inventory.adjust') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $max = self::MAX_QUANTITY;

        return [
            'reason' => ['required', Rule::enum(StockAdjustmentReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.product_variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity_change' => [
                'nullable', 'integer', "between:-{$max},{$max}", 'not_in:0',
                'required_without:items.*.counted_quantity', 'prohibits:items.*.counted_quantity',
            ],
            'items.*.counted_quantity' => [
                'nullable', 'integer', "between:0,{$max}",
                'required_without:items.*.quantity_change',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.quantity_change.not_in' => 'The quantity change cannot be 0.',
            'items.*.quantity_change.required_without' => 'Enter a quantity change or a counted quantity.',
            'items.*.counted_quantity.required_without' => 'Enter a quantity change or a counted quantity.',
            'items.*.quantity_change.prohibits' => 'Use either a quantity change or a counted quantity, not both.',
            'items.*.product_variant_id.distinct' => 'Each variant can appear only once per adjustment.',
        ];
    }
}
