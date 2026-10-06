<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
{
    use CustomerRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->customerRules(CompanyContext::id($this), null, partial: false);
    }
}
