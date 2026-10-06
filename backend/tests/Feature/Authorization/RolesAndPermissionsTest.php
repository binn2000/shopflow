<?php

namespace Tests\Feature\Authorization;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_seeder_creates_the_five_roles_and_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertEqualsCanonicalizing(array_keys(P::ROLES), Role::pluck('name')->all());
        $this->assertDatabaseCount('permissions', count(P::PERMISSIONS));
    }

    public function test_owner_has_every_permission(): void
    {
        $owner = $this->userWithRole(P::OWNER, Company::factory()->create());

        foreach (array_keys(P::PERMISSIONS) as $permission) {
            $this->assertTrue($owner->can($permission), $permission);
        }
    }

    public function test_cashier_cannot_perform_owner_operations(): void
    {
        $cashier = $this->userWithRole(P::CASHIER, Company::factory()->create());

        $this->assertTrue($cashier->can('orders.create'));
        $this->assertTrue($cashier->can('products.view'));
        foreach (['products.create', 'products.delete', 'orders.refund', 'inventory.adjust', 'reports.view', 'stores.update', 'stores.access_all'] as $p) {
            $this->assertFalse($cashier->can($p), $p);
        }
    }

    public function test_warehouse_can_adjust_inventory_but_not_sell(): void
    {
        $warehouse = $this->userWithRole(P::WAREHOUSE, Company::factory()->create());

        $this->assertTrue($warehouse->can('inventory.adjust'));
        $this->assertFalse($warehouse->can('orders.create'));
    }

    public function test_manager_cannot_manage_stores(): void
    {
        $manager = $this->userWithRole(P::MANAGER, Company::factory()->create());

        $this->assertTrue($manager->can('orders.refund'));
        $this->assertFalse($manager->can('stores.update'));
        $this->assertFalse($manager->can('stores.access_all'));
    }

    public function test_super_admin_bypasses_every_check(): void
    {
        $admin = $this->userWithRole(P::SUPER_ADMIN);

        $this->assertTrue($admin->can('reports.view'));
        $this->assertTrue($admin->can('any.future.ability'));
    }

    public function test_user_without_role_has_no_permissions(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('products.view'));
    }
}
