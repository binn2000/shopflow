<?php

namespace App\Http\Requests\Suppliers;

use App\Models\Supplier;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateSupplierRequest extends FormRequest
{
    use SupplierRules;

    /** Policy Response keeps another company's supplier a 404. */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('supplier'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Supplier $supplier */
        $supplier = $this->route('supplier');

        return $this->supplierRules($supplier->company_id, $supplier->id, partial: true);
    }
}
