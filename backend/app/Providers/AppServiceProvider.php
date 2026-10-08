<?php

namespace App\Providers;

use App\Models\GoodsReceipt;
use App\Models\Order;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        // Short, stable aliases in *_type columns (e.g. inventory_transactions.reference_type) instead of
        // class names. Add every model used as a polymorphic reference here (adjustments, orders, …).
        Relation::morphMap([
            'user' => User::class,
            'store' => Store::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_transfer' => StockTransfer::class,
            'order' => Order::class,
            'goods_receipt' => GoodsReceipt::class,
        ]);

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
