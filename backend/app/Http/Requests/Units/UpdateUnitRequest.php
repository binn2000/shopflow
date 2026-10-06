<?php

namespace App\Http\Requests\Units;

use App\Models\Unit;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    /**
     * Returns the policy Response (not bool) so a foreign unit stays a 404.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('unit'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Unit $unit */
        $unit = $this->route('unit');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:120',
                Rule::unique('units', 'name')->where('company_id', $unit->company_id)->ignore($unit->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
