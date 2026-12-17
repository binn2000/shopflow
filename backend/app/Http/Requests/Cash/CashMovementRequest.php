<?php

namespace App\Http\Requests\Cash;

use App\Enums\CashMovementType;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
