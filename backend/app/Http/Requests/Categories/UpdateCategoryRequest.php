<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    /**
     * Returns the policy Response (not bool) so a foreign category stays a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('category'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Category $category */
        $category = $this->route('category');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:120',
                Rule::unique('categories', 'name')->where('company_id', $category->company_id)->ignore($category->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
