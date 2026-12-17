<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

/** Authorisation (users.manage) is checked by the controller through UserPolicy. */
class StoreStaffRequest extends FormRequest
{
    use StaffRules;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->staffRules();
    }
}
