<?php

namespace Tests\Feature\Api\V1\Purchasing;

use App\Models\Company;
use App\Models\Supplier;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    private function as(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company));
    }

    public function test_manager_creates_supplier_with_code_and_normalised_contact(): void
    {
        $this->as(P::MANAGER);

        $res = $this->postJson('/api/v1/suppliers', [
            'name' => '  Coca-Cola Việt Nam ',
            'contact_name' => 'Chị Lan',
            'phone' => '+84 28 3896 1000',
            'email' => ' Sales@Coca-Cola.VN ',
            'tax_code' => '0300792451',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Coca-Cola Việt Nam')
            ->assertJsonPath('data.phone', '02838961000')
            ->assertJsonPath('data.email', 'sales@coca-cola.vn')
            ->assertJsonPath('data.is_active', true);

        $this->assertMatchesRegularExpression('/^SUP-\d{6}$/', $res->json('data.code'));
    }

    public function test_name_is_unique_per_company_including_deleted(): void
    {
        $this->as(P::OWNER);
        $deleted = Supplier::factory()->for($this->company)->create(['name' => 'Vinamilk']);
        $deleted->delete();
        Supplier::factory()->create(['name' => 'Masan']); // other company

        $this->postJson('/api/v1/suppliers', ['name' => 'Vinamilk'])
            ->assertJsonPath('errors.name.0', 'A supplier with this name already exists.');
        $this->postJson('/api/v1/suppliers', ['name' => 'Masan'])->assertCreated();
        $this->postJson('/api/v1/suppliers', ['name' => 'X', 'phone' => '123', 'tax_code' => 'a b'])
            ->assertJsonValidationErrors(['phone', 'tax_code']);
    }

    public function test_list_search_update_and_soft_delete(): void
    {
        $this->as(P::MANAGER);
        $a = Supplier::factory()->for($this->company)->create(['name' => 'Acecook', 'phone' => '0281234567']);
        Supplier::factory()->for($this->company)->create(['name' => 'Bibica', 'is_active' => false]);
        Supplier::factory()->create(['name' => 'Foreign']);

        $this->getJson('/api/v1/suppliers')->assertJsonPath('data.meta.total', 2)->assertJsonPath('data.items.0.name', 'Acecook');
        $this->getJson('/api/v1/suppliers?q=1234')->assertJsonPath('data.items.0.id', $a->id);
        $this->getJson('/api/v1/suppliers?is_active=0')->assertJsonPath('data.items.0.name', 'Bibica');

        $this->patchJson("/api/v1/suppliers/{$a->id}", ['contact_name' => 'Anh Tuấn'])->assertOk()->assertJsonPath('data.contact_name', 'Anh Tuấn');
        $this->deleteJson("/api/v1/suppliers/{$a->id}")->assertOk();
        $this->assertSoftDeleted($a);
    }

    public function test_permissions_and_company_scope(): void
    {
        $supplier = Supplier::factory()->for($this->company)->create();
        $foreign = Supplier::factory()->create();

        $this->as(P::WAREHOUSE);
        $this->getJson('/api/v1/suppliers')->assertOk();
        $this->postJson('/api/v1/suppliers', ['name' => 'X'])->assertForbidden();
        $this->patchJson("/api/v1/suppliers/{$supplier->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/v1/suppliers/{$supplier->id}")->assertForbidden();
        $this->getJson("/api/v1/suppliers/{$foreign->id}")->assertNotFound();

        $this->as(P::CASHIER);
        $this->getJson('/api/v1/suppliers')->assertForbidden();

        $this->as(P::MANAGER);
        $this->patchJson("/api/v1/suppliers/{$foreign->id}", ['name' => 'Y'])->assertNotFound();
    }
}
