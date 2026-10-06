<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for company-scoped models, governed by {$permission}.* permissions (catalog: products.*, ADR-012).
 * Another company's record is reported as 404 so its existence is not revealed.
 * Super Admin is allowed earlier by Gate::before.
 */
abstract class CompanyCatalogPolicy
{
    /** Permission prefix: products.view / products.create / … (customers use "customers"). */
    protected string $permission = 'products';

    public function viewAny(User $user): bool
    {
        return $user->hasPermission("{$this->permission}.view");
    }

    public function view(User $user, Model $model): Response
    {
        return $this->check($user, $model, "{$this->permission}.view");
    }

    public function create(User $user): bool
    {
        return $user->hasPermission("{$this->permission}.create");
    }

    public function update(User $user, Model $model): Response
    {
        return $this->check($user, $model, "{$this->permission}.update");
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->check($user, $model, "{$this->permission}.delete");
    }

    protected function check(User $user, Model $model, string $permission): Response
    {
        if ($model->getAttribute('company_id') !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
