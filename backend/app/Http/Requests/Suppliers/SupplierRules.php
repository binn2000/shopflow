<?php

namespace App\Http\Requests\Suppliers;

use App\Support\Phone;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Name is unique per company (incl. soft-deleted — restore instead). Phone is normalised but not
 * unique: several suppliers may share a switchboard number.
 */
trait SupplierRules
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge(['phone' => Phone::normalize($this->input('phone'))]);
        }
        if ($this->has('email') && is_string($this->input('email'))) {
            $email = trim($this->input('email'));
            $this->merge(['email' => $email === '' ? null : mb_strtolower($email)]);
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function supplierRules(int $companyId, ?int $ignoreId, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $opt = $partial ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'name' => [...$req, 'string', 'max:160', Rule::unique('suppliers', 'name')->where('company_id', $companyId)->ignore($ignoreId)],
            'contact_name' => [...$opt, 'string', 'max:120'],
            'phone' => [
                ...$opt, 'string',
                fn (string $attribute, mixed $value, Closure $fail) => is_string($value) && ! Phone::isValid($value)
                    ? $fail('The phone number is not valid.') : null,
            ],
            'email' => [...$opt, 'string', 'email', 'max:255'],
            'tax_code' => [...$opt, 'string', 'max:32', 'regex:/^[0-9A-Za-z-]+$/'],
            'address' => [...$opt, 'string', 'max:255'],
            'note' => [...$opt, 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'A supplier with this name already exists.'];
    }
}
