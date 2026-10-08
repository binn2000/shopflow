<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * suppliers.view (Warehouse, Manager, Owner) and suppliers.manage for create/update/delete
 * (Manager, Owner). Other company → 404.
 */
class SupplierPolicy extends CompanyCatalogPolicy
{
    protected string $permission = 'suppliers';

    public function create(User $user): bool
    {
        return $user->hasPermission('suppliers.manage');
    }

    public function update(User $user, Model $model): Response
    {
        return $this->check($user, $model, 'suppliers.manage');
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->check($user, $model, 'suppliers.manage');
    }
}
