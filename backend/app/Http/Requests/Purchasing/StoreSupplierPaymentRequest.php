<?php

namespace App\Http\Requests\Purchasing;

use App\Reports\ReportPeriod;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Authorisation (payables.pay + supplier access) is checked by the controller. */
class StoreSupplierPaymentRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1', 'max:'.Money::MAX],
            'method' => ['required', Rule::in(['cash', 'bank_transfer'])],
            'paid_at' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.ReportPeriod::today()->toDateString()],
            'purchase_order_id' => ['sometimes', 'nullable', 'integer'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
