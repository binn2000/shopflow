<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower($request->string('email')->toString()).'|'.$request->ip()));

        // Super Admin bypasses every ability (single place for the bypass).
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // Every catalog permission is a Gate ability: $user->can('products.create'), 'can:products.create' middleware.
        foreach (array_keys(PermissionCatalog::PERMISSIONS) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
