<?php

namespace App\Http\Requests\Cash;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class CloseCashShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'counted_cash' => ['required', 'integer', 'min:0', 'max:'.Money::MAX],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
