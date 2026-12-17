<?php

namespace App\Notifications;

use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who should hear about something in a store: users of its company who hold a permission AND may work in
 * that store (same rule as the API). The backend decides; the app never chooses recipients.
 */
final class Recipients
{
    /** @return Collection<int, User> */
    public static function forStore(Store $store, string $permission, ?int $exceptUserId = null): Collection
    {
        return User::query()
            ->where('company_id', $store->company_id)
            ->when($exceptUserId !== null, fn ($q) => $q->whereKeyNot($exceptUserId))
            ->get()
            ->filter(fn (User $user) => $user->hasPermission($permission) && $user->canAccessStore($store))
            ->values();
    }

    /** @return Collection<int, User> */
    public static function forCompany(int $companyId, string $permission): Collection
    {
        return User::query()
            ->where('company_id', $companyId)
            ->get()
            ->filter(fn (User $user) => $user->hasPermission($permission))
            ->values();
    }
}
