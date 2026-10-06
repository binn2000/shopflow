<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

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
    }
}
