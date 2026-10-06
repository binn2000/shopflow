<?php

namespace App\Policies;

use App\Models\Store;
use App\Models\User;

/**
 * Permission checks only; store scope is enforced by EnsureStoreAccess (store.access) and canAccessStore().
 */
class StorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('stores.view');
    }

    public function view(User $user, Store $store): bool
    {
        return $user->hasPermission('stores.view') && $user->canAccessStore($store);
    }

    public function update(User $user, Store $store): bool
    {
        return $user->hasPermission('stores.update') && $user->canAccessStore($store);
    }
}
