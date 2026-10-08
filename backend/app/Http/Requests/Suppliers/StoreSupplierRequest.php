<?php

namespace App\Http\Requests\Suppliers;

use App\Models\Supplier;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierRequest extends FormRequest
{
    use SupplierRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Supplier::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->supplierRules(CompanyContext::id($this), null, partial: false);
    }
}
