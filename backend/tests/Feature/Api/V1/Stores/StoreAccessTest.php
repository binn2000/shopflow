<?php

namespace Tests\Feature\Api\V1\Stores;

use App\Models\Company;
use App\Models\Store;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StoreAccessTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private Store $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'A Main', 'code' => 'MAIN']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'B Branch', 'code' => 'BR01']);
        $this->foreign = Store::factory()->create(['name' => 'Other Co Store']);
    }

    public function test_cashier_lists_only_assigned_stores(): void
    {
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->main]));

        $this->getJson('/api/v1/stores')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'MAIN');
    }

    public function test_owner_lists_all_company_stores_but_not_other_companies(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $codes = collect($this->getJson('/api/v1/stores')->assertOk()->json('data'))->pluck('code');

        $this->assertEquals(['MAIN', 'BR01'], $codes->all());
    }

    public function test_super_admin_lists_every_store(): void
    {
        Sanctum::actingAs($this->userWithRole(P::SUPER_ADMIN));

        $this->getJson('/api/v1/stores')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_user_cannot_access_unassigned_store_of_same_company(): void
    {
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->main]));

        $this->getJson("/api/v1/stores/{$this->main->id}")->assertOk();
        $this->getJson("/api/v1/stores/{$this->branch->id}")
            ->assertForbidden()
            ->assertJson(['success' => false, 'message' => 'This action is unauthorized.']);
    }

    public function test_store_of_another_company_is_hidden_as_not_found(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->getJson("/api/v1/stores/{$this->foreign->id}")
            ->assertNotFound()
            ->assertJson(['success' => false]);
        $this->patchJson("/api/v1/stores/{$this->foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->assertDatabaseMissing('stores', ['name' => 'Hacked']);
    }

    public function test_owner_can_update_store(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->patchJson("/api/v1/stores/{$this->branch->id}", ['name' => 'Branch Renamed', 'phone' => '0900000000'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Branch Renamed');
        $this->assertDatabaseHas('stores', ['id' => $this->branch->id, 'name' => 'Branch Renamed']);
    }

    public function test_cashier_and_manager_cannot_update_their_own_store(): void
    {
        foreach ([P::CASHIER, P::MANAGER] as $role) {
            Sanctum::actingAs($this->userWithRole($role, $this->company, [$this->main]));

            $this->patchJson("/api/v1/stores/{$this->main->id}", ['name' => 'Nope'])
                ->assertForbidden()
                ->assertJson(['success' => false]);
        }
        $this->assertDatabaseMissing('stores', ['name' => 'Nope']);
    }

    public function test_store_update_validates_unique_code_within_company(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->patchJson("/api/v1/stores/{$this->branch->id}", ['code' => 'MAIN'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_unknown_store_returns_404_envelope(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->getJson('/api/v1/stores/999999')->assertNotFound()->assertJson(['success' => false]);
    }

    public function test_stores_require_authentication(): void
    {
        $this->getJson('/api/v1/stores')->assertUnauthorized();
        $this->getJson("/api/v1/stores/{$this->main->id}")->assertUnauthorized();
    }

    public function test_me_exposes_roles_permissions_and_accessible_stores(): void
    {
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->main]));

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.roles', ['cashier'])
            ->assertJsonPath('data.user.company_id', $this->company->id)
            ->assertJsonCount(1, 'data.user.stores')
            ->assertJsonFragment(['permissions' => ['stores.view', 'products.view', 'orders.view', 'orders.create', 'inventory.view', 'customers.view', 'customers.create', 'cash.manage']]);
    }
}
