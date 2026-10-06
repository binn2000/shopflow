<?php

namespace Tests\Feature\Api\V1\Brands;

use App\Models\Brand;
use App\Models\Company;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $role === P::SUPER_ADMIN ? null : $this->company));
    }

    public function test_index_lists_own_company_brands_by_name_with_filters(): void
    {
        Brand::factory()->for($this->company)->create(['name' => 'Vinamilk']);
        Brand::factory()->for($this->company)->create(['name' => 'Coca-Cola']);
        Brand::factory()->for($this->company)->create(['name' => 'Old Brand', 'is_active' => false]);
        Brand::factory()->create(['name' => 'Foreign Brand']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/brands')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Coca-Cola')
            ->assertJsonPath('data.meta.total', 3);
        $this->getJson('/api/v1/brands?q=vina')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/brands?is_active=0')->assertJsonPath('data.items.0.name', 'Old Brand');
        $this->getJson('/api/v1/brands?q=_')->assertJsonCount(0, 'data.items'); // "_" is literal
        $this->getJson('/api/v1/brands?per_page=0')->assertUnprocessable();
    }

    public function test_manager_creates_updates_and_deletes_brand(): void
    {
        $this->actingAsRole(P::MANAGER);

        $id = $this->postJson('/api/v1/brands', ['name' => 'Orion', 'description' => 'Snacks maker'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Orion')
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');
        $this->assertDatabaseHas('brands', ['id' => $id, 'company_id' => $this->company->id]);

        $this->patchJson("/api/v1/brands/{$id}", ['is_active' => false, 'description' => null])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.description', null);

        $this->deleteJson("/api/v1/brands/{$id}")->assertOk();
        $this->assertDatabaseMissing('brands', ['id' => $id]);
    }

    public function test_name_is_required_and_unique_per_company(): void
    {
        $existing = Brand::factory()->for($this->company)->create(['name' => 'Vinamilk']);
        Brand::factory()->create(['name' => 'Orion']);
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/brands', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/brands', ['name' => 'Vinamilk'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/brands', ['name' => 'Orion'])->assertCreated();
        $this->patchJson("/api/v1/brands/{$existing->id}", ['name' => 'Orion'])->assertUnprocessable();
        $this->patchJson("/api/v1/brands/{$existing->id}", ['name' => 'Vinamilk'])->assertOk();
    }

    public function test_cashier_and_warehouse_are_read_only(): void
    {
        $brand = Brand::factory()->for($this->company)->create(['name' => 'Locked']);

        foreach ([P::CASHIER, P::WAREHOUSE] as $role) {
            $this->actingAsRole($role);

            $this->getJson("/api/v1/brands/{$brand->id}")->assertOk()->assertJsonPath('data.name', 'Locked');
            $this->postJson('/api/v1/brands', ['name' => 'X'])->assertForbidden()->assertJson(['success' => false]);
            $this->patchJson("/api/v1/brands/{$brand->id}", ['name' => 'Y'])->assertForbidden();
            $this->deleteJson("/api/v1/brands/{$brand->id}")->assertForbidden();
        }
        $this->assertDatabaseHas('brands', ['id' => $brand->id, 'name' => 'Locked']);
    }

    public function test_other_company_brand_is_not_found_and_company_id_cannot_be_injected(): void
    {
        $other = Company::factory()->create();
        $foreign = Brand::factory()->for($other)->create(['name' => 'Foreign']);
        $this->actingAsRole(P::OWNER);

        $this->getJson("/api/v1/brands/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/brands/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/v1/brands/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseHas('brands', ['id' => $foreign->id, 'name' => 'Foreign']);

        $this->postJson('/api/v1/brands', ['name' => 'Mine', 'company_id' => $other->id])->assertCreated();
        $this->assertDatabaseHas('brands', ['name' => 'Mine', 'company_id' => $this->company->id]);
    }

    public function test_super_admin_uses_company_header(): void
    {
        Brand::factory()->for($this->company)->create(['name' => 'Vinamilk']);
        $this->actingAsRole(P::SUPER_ADMIN);

        $this->getJson('/api/v1/brands')->assertForbidden();
        $this->getJson('/api/v1/brands', ['X-Company-Id' => (string) $this->company->id])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'Vinamilk');
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/brands')->assertUnauthorized();
    }
}
