<?php

namespace App\Http\Requests\Purchasing;

use App\Reports\ReportPeriod;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Authorisation (payables.pay + supplier access) is checked by the controller. */
class UpdateSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX],
            'method' => ['sometimes', Rule::in(['cash', 'bank_transfer'])],
            'paid_at' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.ReportPeriod::today()->toDateString()],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
