<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\Role;
use App\Models\User;
use App\Support\UserAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a user of the company (ADR-030). Nobody can lock themselves out: no deactivating or re-roling your own
 * account. Deactivating, or setting a new password, signs the user out everywhere (all tokens are revoked).
 */
class UpdateStaffUser
{
    /**
     * @param  array{name?: string, email?: string, password?: string, roles?: list<string>, store_ids?: list<int>, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function execute(User $actor, User $target, array $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($target->id);
            $self = $actor->is($user);

            if ($self && array_key_exists('is_active', $data) && $data['is_active'] === false) {
                throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
            }
            $before = UserAccess::snapshot($user);
            if ($self && isset($data['roles']) && collect($data['roles'])->sort()->values()->all() !== $before['roles']) {
                throw ValidationException::withMessages(['roles' => 'You cannot change your own roles.']);
            }

            $profile = array_intersect_key($data, array_flip(['name', 'email', 'password']));
            if (isset($profile['email'])) {
                $profile['email'] = mb_strtolower($profile['email']);
            }
            $user->forceFill($profile);
            $wasActive = $user->is_active;
            if (array_key_exists('is_active', $data)) {
                $user->is_active = (bool) $data['is_active'];
            }
            $user->save();

            if (isset($data['roles'])) {
                $user->roles()->sync(Role::query()->whereIn('name', $data['roles'])->pluck('id')->all());
            }
            if (isset($data['store_ids'])) {
                $user->stores()->sync($data['store_ids']);
            }
            UserAccess::auditChange($user, $before);

            if (isset($data['password']) || ($wasActive && ! $user->is_active)) {
                $user->tokens()->delete(); // sign out everywhere
                Audit::record(
                    AuditEvent::UserSessionsRevoked,
                    "Signed {$user->name} out everywhere",
                    $user,
                    $actor,
                    context: ['reason' => isset($data['password']) ? 'password reset' : 'deactivated'],
                );
            }

            return $user->refresh();
        });
    }
}
