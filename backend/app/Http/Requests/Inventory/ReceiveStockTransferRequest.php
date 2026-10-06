<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

/**
 * items is optional: omitted = everything arrived as sent. Listed lines override; unlisted = as sent.
 */
class ReceiveStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.adjust') ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['sometimes', 'array', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity_received' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, int>|null variant id => received
     */
    public function receivedQuantities(): ?array
    {
        $items = $this->validated('items');
        if ($items === null) {
            return null;
        }

        $map = [];
        foreach ($items as $item) {
            $map[(int) $item['product_variant_id']] = (int) $item['quantity_received'];
        }

        return $map;
    }
}
