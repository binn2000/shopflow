<?php

namespace App\Http\Requests\Brands;

use App\Models\Brand;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateBrandRequest extends FormRequest
{
    /**
     * Returns the policy Response (not bool) so a foreign brand stays a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('brand'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Brand $brand */
        $brand = $this->route('brand');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:120',
                Rule::unique('brands', 'name')->where('company_id', $brand->company_id)->ignore($brand->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
