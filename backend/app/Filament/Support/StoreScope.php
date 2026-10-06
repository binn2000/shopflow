<?php

namespace App\Filament\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Same store rule as the API (User::canAccessStore): without "stores.access_all"
 * a user only sees rows of the stores assigned to them.
 */
final class StoreScope
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $storeColumn): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        if (! $user->isSuperAdmin() && ! $user->hasPermission('stores.access_all')) {
            $query->whereIn($storeColumn, $user->stores()->select('stores.id'));
        }

        return $query;
    }
}
