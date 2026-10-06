<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for company-scoped catalog models, governed by products.* permissions (ADR-012).
 * Another company's record is reported as 404 so its existence is not revealed.
 * Super Admin is allowed earlier by Gate::before.
 */
abstract class CompanyCatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.view');
    }

    public function view(User $user, Model $model): Response
    {
        return $this->check($user, $model, 'products.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('products.create');
    }

    public function update(User $user, Model $model): Response
    {
        return $this->check($user, $model, 'products.update');
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->check($user, $model, 'products.delete');
    }

    protected function check(User $user, Model $model, string $permission): Response
    {
        if ($model->getAttribute('company_id') !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
