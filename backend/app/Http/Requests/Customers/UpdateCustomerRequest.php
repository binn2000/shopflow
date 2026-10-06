<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCustomerRequest extends FormRequest
{
    use CustomerRules;

    /** Policy Response keeps another company's customer a 404. */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('customer'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');

        return $this->customerRules($customer->company_id, $customer->id, partial: true);
    }
}
