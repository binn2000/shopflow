<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Company user management (admin panel). Super Admin is allowed by Gate::before.
 * Users of another company (or platform users without company) → 404.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.view');
    }

    public function view(User $user, User $model): Response
    {
        return $this->check($user, $model, 'users.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function update(User $user, User $model): Response
    {
        return $this->check($user, $model, 'users.manage');
    }

    public function delete(User $user, User $model): Response
    {
        if ($user->is($model)) {
            return Response::deny('You cannot delete your own account.');
        }

        return $this->check($user, $model, 'users.manage');
    }

    private function check(User $user, User $model, string $permission): Response
    {
        if ($user->company_id === null || $model->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
