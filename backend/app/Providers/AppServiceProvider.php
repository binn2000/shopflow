<?php

namespace App\Providers;

use App\Models\Brand;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Export;
use App\Models\GoodsReceipt;
use App\Models\OnlineOrder;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockConflict;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\Unit;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Filament\Actions\Action;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // Admin panel: every label (explicit or generated from the field name) goes through the translator.
        foreach ([
            Component::class,
            Column::class,
            BaseFilter::class,
            Action::class,
        ] as $filamentComponent) {
            $filamentComponent::configureUsing(fn ($component) => method_exists($component, 'translateLabel') ? $component->translateLabel() : null);
        }

        // Production sits behind a TLS-terminating proxy: generate https URLs (signed export links, Filament assets).
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Short, stable aliases in *_type columns (e.g. inventory_transactions.reference_type) instead of
        // class names. Add every model used as a polymorphic reference here (adjustments, orders, …).
        Relation::morphMap([
            'user' => User::class,
            'store' => Store::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_transfer' => StockTransfer::class,
            'order' => Order::class,
            'online_order' => OnlineOrder::class,
            'stock_conflict' => StockConflict::class,
            'goods_receipt' => GoodsReceipt::class,
            'order_return' => OrderReturn::class,
            'cash_shift' => CashShift::class,
            'supplier_return' => SupplierReturn::class,
            'supplier_payment' => SupplierPayment::class,
            'product' => Product::class,
            'product_variant' => ProductVariant::class,
            'customer' => Customer::class,
            'supplier' => Supplier::class,
            'category' => Category::class,
            'brand' => Brand::class,
            'unit' => Unit::class,
            'purchase_order' => PurchaseOrder::class,
            'export' => Export::class,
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
