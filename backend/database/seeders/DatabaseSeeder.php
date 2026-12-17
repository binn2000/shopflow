<?php

namespace Database\Seeders;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\ManageVariants;
use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Enums\InventoryTransactionType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Model events stay ON: seeders must go through the same paths as the app (e.g. Customer codes).

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // Demo accounts all share a well-known password: refuse to create them on a production system (TASK-034).
        // Create the first real owner with `php artisan shopflow:create-owner` instead.
        if (app()->isProduction()) {
            return;
        }

        // Local development data only (never seed this in production). Idempotent.
        $company = Company::firstOrCreate(['name' => 'ShopFlow Demo']);
        $main = Store::firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main Store']);
        $branch = Store::firstOrCreate(['company_id' => $company->id, 'code' => 'BR01'], ['name' => 'Branch 1']);

        $accounts = [
            ['admin@shopflow.test', 'Dev Admin', PermissionCatalog::SUPER_ADMIN, null, []],
            ['owner@shopflow.test', 'Demo Owner', PermissionCatalog::OWNER, $company->id, []],
            ['manager@shopflow.test', 'Demo Manager', PermissionCatalog::MANAGER, $company->id, [$main->id, $branch->id]],
            ['cashier@shopflow.test', 'Demo Cashier', PermissionCatalog::CASHIER, $company->id, [$main->id]],
            ['warehouse@shopflow.test', 'Demo Warehouse', PermissionCatalog::WAREHOUSE, $company->id, [$main->id]],
        ];

        foreach ($accounts as [$email, $name, $role, $companyId, $storeIds]) {
            $user = User::firstOrNew(['email' => $email]);
            if (! $user->exists) {
                $user->fill(['name' => $name, 'password' => 'password']);
                $user->email_verified_at = now();
            }
            $user->company_id = $companyId;
            $user->save();
            $user->roles()->sync([Role::where('name', $role)->value('id')]);
            $user->stores()->sync($storeIds);
        }

        foreach (['Beverages', 'Snacks', 'Dairy', 'Bakery', 'Household'] as $i => $name) {
            Category::firstOrNew(['company_id' => $company->id, 'name' => $name])
                ->forceFill(['company_id' => $company->id, 'sort_order' => $i])
                ->save();
        }

        foreach (['Vinamilk', 'Coca-Cola', 'Orion', 'Unilever'] as $name) {
            Brand::firstOrNew(['company_id' => $company->id, 'name' => $name])
                ->forceFill(['company_id' => $company->id])
                ->save();
        }

        foreach (['Bottle', 'Can', 'Pack', 'Box', 'Piece'] as $name) {
            Unit::firstOrNew(['company_id' => $company->id, 'name' => $name])
                ->forceFill(['company_id' => $company->id])
                ->save();
        }

        $id = fn (string $model, string $name) => $model::where('company_id', $company->id)->where('name', $name)->value('id');
        // [sku, name, price VND, cost VND, category, brand, unit] — sku/price go to the default variant.
        $products = [
            ['COKE-330', 'Coca-Cola', 12000, 9000, 'Beverages', 'Coca-Cola', 'Can'],
            ['MILK-180', 'Vinamilk Fresh Milk 180ml', 8000, 6200, 'Dairy', 'Vinamilk', 'Box'],
            ['CHOCOPIE-12', 'Orion Choco Pie 12pcs', 55000, 43000, 'Snacks', 'Orion', 'Box'],
            ['OMO-800', 'OMO Detergent 800g', 45000, 36000, 'Household', 'Unilever', 'Pack'],
            ['BAG', 'Plastic bag', 0, null, null, null, 'Piece'],
        ];
        foreach ($products as [$sku, $name, $price, $cost, $category, $brand, $unit]) {
            if (ProductVariant::withTrashed()->where('company_id', $company->id)->where('sku', $sku)->exists()) {
                continue;
            }
            app(CreateProduct::class)->execute($company->id, [
                'name' => $name,
                'sku' => $sku,
                'price' => $price,
                'cost_price' => $cost,
                'category_id' => $category ? $id(Category::class, $category) : null,
                'brand_id' => $brand ? $id(Brand::class, $brand) : null,
                'unit_id' => $id(Unit::class, $unit),
            ]);
        }

        // Plastic bags are sold but not stock-tracked (no inventory, never blocks a sale).
        ProductVariant::where('company_id', $company->id)->where('sku', 'BAG')->first()?->product
            ?->update(['track_inventory' => false]);

        // A multi-variant demo product.
        $coke = ProductVariant::where('company_id', $company->id)->where('sku', 'COKE-330')->first()?->product;
        if ($coke && ! ProductVariant::withTrashed()->where('company_id', $company->id)->where('sku', 'COKE-1500')->exists()) {
            $coke->defaultVariant?->update(['name' => 'Can 330ml']);
            app(ManageVariants::class)->create($coke, ['name' => 'Bottle 1.5L', 'sku' => 'COKE-1500', 'price' => 22000, 'cost_price' => 17000]);
        }

        // Demo EAN-13 barcodes (valid check digits, fictitious 893 prefix numbers). Only fills empty ones.
        $barcodes = [
            'COKE-330' => '8930000000019', 'COKE-1500' => '8930000000026', 'MILK-180' => '8930000000033',
            'CHOCOPIE-12' => '8930000000040', 'OMO-800' => '8930000000057',
        ];
        foreach ($barcodes as $sku => $barcode) {
            ProductVariant::where('company_id', $company->id)->where('sku', $sku)->whereNull('barcode')
                ->update(['barcode' => $barcode]);
        }

        // Demo opening stock through InventoryService (writes ledger rows). Only for stores without stock yet.
        $opening = ['MAIN' => ['COKE-330' => 48, 'COKE-1500' => 12, 'MILK-180' => 60, 'CHOCOPIE-12' => 6, 'OMO-800' => 0],
            'BR01' => ['COKE-330' => 24, 'MILK-180' => 3]];
        foreach ($opening as $code => $stock) {
            $store = Store::where('company_id', $company->id)->where('code', $code)->firstOrFail();
            if (Inventory::where('store_id', $store->id)->exists()) {
                continue;
            }
            $lines = [];
            foreach (array_filter($stock) as $sku => $qty) {
                $lines[] = new StockLine(ProductVariant::where('company_id', $company->id)->where('sku', $sku)->value('id'), $qty);
            }
            app(InventoryService::class)->move($store, InventoryTransactionType::AdjustmentIn, $lines, note: 'Demo opening stock');
            Inventory::where('store_id', $store->id)->update(['low_stock_threshold' => 10]);
        }

        // Demo customers (idempotent by phone).
        foreach ([['Nguyễn Văn An', '0912345678', 'an.nguyen@example.com'], ['Trần Thị Bình', '0987654321', null], ['Lê Văn Cường', '0909111222', null]] as [$name, $phone, $email]) {
            Customer::firstOrNew(['company_id' => $company->id, 'phone' => $phone])
                ->forceFill(['company_id' => $company->id, 'name' => $name, 'email' => $email])
                ->save();
        }
        Customer::withTrashed()->whereNull('code')->each(fn (Customer $c) => $c->assignCode()); // backfill

        // Demo suppliers (idempotent by name) and one placed purchase order waiting for delivery.
        foreach ([['Coca-Cola Beverages Vietnam', 'Chị Lan', '02838961000'], ['Vinamilk', 'Anh Minh', '02854155555']] as [$name, $contact, $phone]) {
            Supplier::firstOrCreate(['company_id' => $company->id, 'name' => $name], ['contact_name' => $contact, 'phone' => $phone]);
        }
        if (! PurchaseOrder::where('company_id', $company->id)->exists()) {
            $owner = User::where('email', 'owner@shopflow.test')->firstOrFail();
            $supplier = Supplier::where('company_id', $company->id)->where('name', 'Coca-Cola Beverages Vietnam')->firstOrFail();
            $variant = ProductVariant::where('company_id', $company->id)->where('sku', 'COKE-330')->firstOrFail();
            $po = app(CreatePurchaseOrder::class)->execute($main, $supplier, $owner, [
                'expected_at' => now()->addDays(3)->toDateString(),
                'note' => 'Demo order',
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 48, 'unit_cost' => 7500]],
            ]);
            app(ChangePurchaseOrderStatus::class)->place($po, $owner);
        }
    }
}
