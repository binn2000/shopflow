<?php

namespace App\Policies;

use App\Models\StockConflict;
use App\Models\User;

/** Reconciling stock is a manager's job (orders.review), for their own stores. Conflicts are never created by hand. */
class StockConflictPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.review');
    }

    public function view(User $user, StockConflict $conflict): bool
    {
        return $this->resolve($user, $conflict);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function resolve(User $user, StockConflict $conflict): bool
    {
        return $conflict->store->company_id === $user->company_id
            && $user->hasPermission('orders.review')
            && $user->canAccessStore($conflict->store);
    }
}
