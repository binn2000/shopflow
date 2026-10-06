<?php

namespace App\Http\Requests\Customers;

use App\Support\Phone;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Phone is normalised in prepareForValidation() so uniqueness is checked on the stored form.
 */
trait CustomerRules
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
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function customerRules(int $companyId, ?int $ignoreId, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $opt = $partial ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'name' => [...$req, 'string', 'max:120'],
            'phone' => [
                ...$opt, 'string',
                fn (string $attribute, mixed $value, Closure $fail) => is_string($value) && ! Phone::isValid($value)
                    ? $fail('The phone number is not valid.') : null,
                Rule::unique('customers', 'phone')->where('company_id', $companyId)->ignore($ignoreId),
            ],
            'email' => [
                ...$opt, 'string', 'email', 'max:255',
                Rule::unique('customers', 'email')->where('company_id', $companyId)->ignore($ignoreId),
            ],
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
        return [
            'phone.unique' => 'A customer with this phone number already exists.',
            'email.unique' => 'A customer with this email already exists.',
        ];
    }
}
