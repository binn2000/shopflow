<?php

namespace App\Http\Requests\Cash;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

/** Authorisation (cash.manage + store access) is checked by the controller and the store middleware. */
class OpenCashShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'opening_float' => ['required', 'integer', 'min:0', 'max:'.Money::MAX],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
