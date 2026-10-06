<?php

namespace Tests\Feature\Api\V1\Products;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Unit;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Category $category;

    private Brand $brand;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->category = Category::factory()->for($this->company)->create(['name' => 'Beverages']);
        $this->brand = Brand::factory()->for($this->company)->create(['name' => 'Coca-Cola']);
        $this->unit = Unit::factory()->for($this->company)->create(['name' => 'Can']);
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $role === P::SUPER_ADMIN ? null : $this->company));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Coke 330ml',
            'sku' => 'COKE-330',
            'price' => 12000,
            'cost_price' => 9000,
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'unit_id' => $this->unit->id,
            ...$overrides,
        ];
    }

    public function test_manager_creates_product_with_integer_vnd_prices_and_lookups(): void
    {
        $this->actingAsRole(P::MANAGER);

        $this->postJson('/api/v1/products', $this->payload(['description' => 'Classic']))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Coke 330ml')
            ->assertJsonPath('data.price', 12000)
            ->assertJsonPath('data.cost_price', 9000)
            ->assertJsonPath('data.track_inventory', true)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.category', ['id' => $this->category->id, 'name' => 'Beverages'])
            ->assertJsonPath('data.brand.name', 'Coca-Cola')
            ->assertJsonPath('data.unit.name', 'Can');

        $this->assertDatabaseHas('product_variants', ['sku' => 'COKE-330', 'price' => 12000, 'company_id' => $this->company->id, 'is_default' => true]);
    }

    public function test_lookups_are_optional(): void
    {
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/products', ['name' => 'Plastic bag', 'sku' => 'BAG', 'price' => 0])
            ->assertCreated()
            ->assertJsonPath('data.category', null)
            ->assertJsonPath('data.cost_price', null);
    }

    public function test_validation_rules(): void
    {
        Product::factory()->for($this->company)->create(['sku' => 'TAKEN']);
        Product::factory()->create(['sku' => 'OTHER-CO']); // other company: same SKU allowed
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/products', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'sku', 'price']);
        $this->postJson('/api/v1/products', $this->payload(['sku' => 'TAKEN']))->assertJsonValidationErrors(['sku']);
        $this->postJson('/api/v1/products', $this->payload(['sku' => 'has space']))->assertJsonValidationErrors(['sku']);
        $this->postJson('/api/v1/products', $this->payload(['price' => 12000.5]))->assertJsonValidationErrors(['price']);
        $this->postJson('/api/v1/products', $this->payload(['price' => -1]))->assertJsonValidationErrors(['price']);
        $this->postJson('/api/v1/products', $this->payload(['cost_price' => '9.5']))->assertJsonValidationErrors(['cost_price']);
        $this->postJson('/api/v1/products', $this->payload(['price' => 1_000_000_000_001]))->assertJsonValidationErrors(['price']);
        $this->postJson('/api/v1/products', $this->payload(['sku' => 'OTHER-CO']))->assertCreated();
    }

    public function test_lookups_from_another_company_are_rejected(): void
    {
        $foreignCategory = Category::factory()->create();
        $foreignBrand = Brand::factory()->create();
        $foreignUnit = Unit::factory()->create();
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/products', $this->payload([
            'category_id' => $foreignCategory->id,
            'brand_id' => $foreignBrand->id,
            'unit_id' => $foreignUnit->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'brand_id', 'unit_id']);
    }

    public function test_index_searches_filters_sorts_and_paginates(): void
    {
        $snacks = Category::factory()->for($this->company)->create(['name' => 'Snacks']);
        Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'C-1', 'price' => 12000, 'category_id' => $this->category->id]);
        Product::factory()->for($this->company)->create(['name' => 'Pepsi', 'sku' => 'P-1', 'price' => 11000, 'category_id' => $this->category->id]);
        Product::factory()->for($this->company)->create(['name' => 'Chips', 'sku' => 'CH-9', 'price' => 20000, 'category_id' => $snacks->id, 'is_active' => false]);
        Product::factory()->create(['name' => 'Foreign Coke']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Chips')
            ->assertJsonPath('data.items.1.category.name', 'Beverages');
        $this->getJson('/api/v1/products?q=coke')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/products?q=ch-9')->assertJsonPath('data.items.0.name', 'Chips'); // by SKU
        $this->getJson("/api/v1/products?category_id={$this->category->id}")->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/products?is_active=1')->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/products?sort=-price')->assertJsonPath('data.items.0.name', 'Chips');
        $this->getJson('/api/v1/products?sort=price')->assertJsonPath('data.items.0.name', 'Pepsi');
        $this->getJson('/api/v1/products?per_page=2')->assertJsonCount(2, 'data.items')->assertJsonPath('data.meta.last_page', 2);
        $this->getJson('/api/v1/products?sort=company_id')->assertUnprocessable();
    }

    public function test_update_product(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1', 'price' => 1000]);
        Product::factory()->for($this->company)->create(['sku' => 'B-1']);
        $this->actingAsRole(P::MANAGER);

        $this->patchJson("/api/v1/products/{$product->id}", ['sku' => 'A-1'])->assertOk();
        $this->patchJson("/api/v1/products/{$product->id}", ['sku' => 'B-1'])->assertJsonValidationErrors(['sku']);
        $this->patchJson("/api/v1/products/{$product->id}", ['price' => 15000, 'category_id' => $this->category->id, 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.price', 15000)
            ->assertJsonPath('data.category.name', 'Beverages')
            ->assertJsonPath('data.is_active', false);
        $this->patchJson("/api/v1/products/{$product->id}", ['category_id' => null])->assertOk()->assertJsonPath('data.category', null);
        $this->patchJson("/api/v1/products/{$product->id}", ['price' => null])->assertJsonValidationErrors(['price']);
    }

    public function test_delete_is_soft_and_keeps_sku_reserved(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'GONE']);
        $this->actingAsRole(P::OWNER);

        $this->deleteJson("/api/v1/products/{$product->id}")->assertOk();
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->getJson("/api/v1/products/{$product->id}")->assertNotFound();
        $this->getJson('/api/v1/products')->assertJsonCount(0, 'data.items');
        $this->postJson('/api/v1/products', $this->payload(['sku' => 'GONE']))->assertJsonValidationErrors(['sku']);
    }

    public function test_cashier_and_warehouse_cannot_modify_products(): void
    {
        $product = Product::factory()->for($this->company)->create(['price' => 5000]);

        foreach ([P::CASHIER, P::WAREHOUSE] as $role) {
            $this->actingAsRole($role);

            $this->getJson("/api/v1/products/{$product->id}")->assertOk();
            $this->postJson('/api/v1/products', $this->payload())->assertForbidden();
            $this->patchJson("/api/v1/products/{$product->id}", ['price' => 1])->assertForbidden();
            $this->deleteJson("/api/v1/products/{$product->id}")->assertForbidden();
        }
        $this->assertDatabaseHas('products', ['id' => $product->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('product_variants', ['product_id' => $product->id, 'price' => 5000]);
    }

    public function test_other_company_product_is_not_found(): void
    {
        $foreign = Product::factory()->create(['price' => 1000]);
        $this->actingAsRole(P::OWNER);

        $this->getJson("/api/v1/products/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/products/{$foreign->id}", ['price' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/products/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $foreign->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('product_variants', ['product_id' => $foreign->id, 'price' => 1000]);
    }

    public function test_company_id_cannot_be_injected(): void
    {
        $other = Company::factory()->create();
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/products', $this->payload(['company_id' => $other->id]))->assertCreated();
        $this->assertDatabaseHas('product_variants', ['sku' => 'COKE-330', 'company_id' => $this->company->id]);
    }

    public function test_super_admin_uses_company_header(): void
    {
        $this->actingAsRole(P::SUPER_ADMIN);

        $this->postJson('/api/v1/products', $this->payload())->assertForbidden();
        $this->postJson('/api/v1/products', $this->payload(), ['X-Company-Id' => (string) $this->company->id])->assertCreated();
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();
    }
}
