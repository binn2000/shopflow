<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Only settings — quantities change through stock adjustments (TASK-011), never here.
 */
class UpdateStockSettingsRequest extends FormRequest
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
            'low_stock_threshold' => ['present', 'nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
