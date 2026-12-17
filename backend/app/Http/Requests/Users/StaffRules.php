<?php

namespace App\Http\Requests\Users;

use App\Models\Role;
use App\Models\Store;
use App\Support\Authorization\PermissionCatalog;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** The rules the admin panel's user form uses, for the API (ADR-030). */
trait StaffRules
{
    /** @return array<int, mixed> */
    protected function rolesRule(bool $required): array
    {
        return [
            $required ? 'required' : 'sometimes', 'array', 'min:1', 'max:5',
            function (string $attribute, mixed $value, Closure $fail) {
                $names = array_unique(array_map('strval', (array) $value));
                if (in_array(PermissionCatalog::SUPER_ADMIN, $names, true)) {
                    $fail('The Super Admin role cannot be assigned here.');

                    return;
                }
                if (Role::whereIn('name', $names)->count() !== count($names)) {
                    $fail('Unknown role.');
                }
            },
        ];
    }

    /** @return array<string, array<int, mixed>> */
    protected function staffRules(?int $ignoreUserId = null, bool $creating = true): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'email' => [$presence, 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'password' => [$creating ? 'required' : 'sometimes', Password::min(8)],
            'roles' => $this->rolesRule($creating),
            'roles.*' => ['string'],
            'store_ids' => [
                'sometimes', 'array',
                function (string $attribute, mixed $value, Closure $fail) {
                    $ids = array_values(array_unique(array_map('intval', (array) $value)));
                    $valid = Store::query()->whereIn('id', $ids)->where('company_id', CompanyContext::id($this))->count();
                    if ($valid !== count($ids)) {
                        $fail('Only stores of this company can be assigned.');
                    }
                },
            ],
            'store_ids.*' => ['integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
