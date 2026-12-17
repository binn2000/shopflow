<?php

namespace App\Actions\Users;

use App\Models\Role;
use App\Models\User;
use App\Support\UserAccess;
use Illuminate\Support\Facades\DB;

/** Creates a user of a company with roles and stores, and puts the access on the audit trail (ADR-030). */
class CreateStaffUser
{
    /**
     * @param  array{name: string, email: string, password: string, roles: list<string>, store_ids?: list<int>, is_active?: bool}  $data
     */
    public function execute(int $companyId, array $data): User
    {
        return DB::transaction(function () use ($companyId, $data) {
            $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => $data['password']]);
            $user->forceFill(['company_id' => $companyId, 'is_active' => $data['is_active'] ?? true])->save();

            $user->roles()->sync(Role::query()->whereIn('name', $data['roles'])->pluck('id')->all());
            $user->stores()->sync($data['store_ids'] ?? []);
            UserAccess::auditChange($user, ['roles' => [], 'stores' => []]);

            return $user->refresh();
        });
    }
}
