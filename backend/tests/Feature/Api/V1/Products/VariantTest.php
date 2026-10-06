<?php

namespace Tests\Feature\Api\V1\Products;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class VariantTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->product = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE-330', 'price' => 12000]);
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company));
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/products/{$this->product->id}/variants{$suffix}";
    }

    private function defaults(): array
    {
        return ProductVariant::where('product_id', $this->product->id)->where('is_default', true)->pluck('sku')->all();
    }

    public function test_creating_a_product_creates_exactly_one_default_variant(): void
    {
        $this->actingAsRole(P::OWNER);

        $res = $this->postJson('/api/v1/products', ['name' => 'Milk', 'sku' => 'MILK-1', 'price' => 8000])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'MILK-1')
            ->assertJsonPath('data.price', 8000)
            ->assertJsonCount(1, 'data.variants')
            ->assertJsonPath('data.variants.0.is_default', true)
            ->assertJsonPath('data.variants.0.name', 'Default');

        $this->assertSame($res->json('data.default_variant_id'), $res->json('data.variants.0.id'));
    }

    public function test_product_shortcut_fields_update_the_default_variant(): void
    {
        $this->actingAsRole(P::MANAGER);

        $this->patchJson("/api/v1/products/{$this->product->id}", ['price' => 13000, 'sku' => 'COKE-330B'])
            ->assertOk()
            ->assertJsonPath('data.price', 13000)
            ->assertJsonPath('data.sku', 'COKE-330B');
        $this->assertSame(['COKE-330B'], $this->defaults());
        $this->assertDatabaseCount('product_variants', 1);
    }

    public function test_add_list_and_update_variants(): void
    {
        $this->actingAsRole(P::MANAGER);

        $id = $this->postJson($this->url(), ['name' => 'Bottle 1.5L', 'sku' => 'COKE-1500', 'price' => 22000, 'cost_price' => 17000])
            ->assertCreated()
            ->assertJsonPath('data.is_default', false)
            ->assertJsonPath('data.price', 22000)
            ->json('data.id');

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.sku', 'COKE-330') // default first
            ->assertJsonPath('data.1.sku', 'COKE-1500');

        $this->patchJson($this->url("/{$id}"), ['price' => 21000, 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.price', 21000)
            ->assertJsonPath('data.is_active', false);

        $this->getJson("/api/v1/products/{$this->product->id}")
            ->assertJsonPath('data.price', 12000) // product shortcut still = default variant
            ->assertJsonCount(2, 'data.variants');
    }

    public function test_switching_default_keeps_exactly_one_default(): void
    {
        $this->actingAsRole(P::OWNER);
        $id = $this->postJson($this->url(), ['name' => 'Big', 'sku' => 'BIG', 'price' => 20000, 'is_default' => true])
            ->assertCreated()
            ->assertJsonPath('data.is_default', true)
            ->json('data.id');

        $this->assertSame(['BIG'], $this->defaults());
        $this->getJson("/api/v1/products/{$this->product->id}")->assertJsonPath('data.price', 20000);

        $old = ProductVariant::where('sku', 'COKE-330')->value('id');
        $this->patchJson($this->url("/{$old}"), ['is_default' => true])->assertOk();
        $this->assertSame(['COKE-330'], $this->defaults());
        $this->assertFalse(ProductVariant::find($id)->is_default);
    }

    public function test_default_variant_cannot_be_unset_deactivated_or_deleted(): void
    {
        $this->actingAsRole(P::OWNER);
        $default = $this->product->defaultVariant;

        $this->patchJson($this->url("/{$default->id}"), ['is_default' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['is_default']);
        $this->patchJson($this->url("/{$default->id}"), ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['is_active']);
        $this->deleteJson($this->url("/{$default->id}"))
            ->assertStatus(409)
            ->assertJson(['success' => false, 'message' => 'The default variant cannot be deleted. Mark another variant as default first.']);

        $this->assertSame(['COKE-330'], $this->defaults());
        $this->assertTrue($default->fresh()->is_active);
    }

    public function test_inactive_variant_cannot_become_default(): void
    {
        $this->actingAsRole(P::OWNER);
        $v = ProductVariant::factory()->for($this->product)->create(['is_active' => false]);

        $this->patchJson($this->url("/{$v->id}"), ['is_default' => true, 'is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['is_active']);
        $this->assertSame(['COKE-330'], $this->defaults());
    }

    public function test_non_default_variant_is_soft_deleted_and_sku_stays_reserved(): void
    {
        $this->actingAsRole(P::OWNER);
        $v = ProductVariant::factory()->for($this->product)->create(['sku' => 'OLD-SKU']);

        $this->deleteJson($this->url("/{$v->id}"))->assertOk();
        $this->assertSoftDeleted($v);
        $this->getJson($this->url())->assertJsonCount(1, 'data');
        $this->postJson($this->url(), ['name' => 'Again', 'sku' => 'OLD-SKU', 'price' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['sku']);
    }

    public function test_sku_is_unique_across_all_variants_of_the_company(): void
    {
        Product::factory()->create(['sku' => 'FOREIGN-SKU']); // other company
        $this->actingAsRole(P::OWNER);

        $this->postJson($this->url(), ['name' => 'Dup', 'sku' => 'COKE-330', 'price' => 1])->assertJsonValidationErrors(['sku']);
        $this->postJson('/api/v1/products', ['name' => 'Dup', 'sku' => 'COKE-330', 'price' => 1])->assertJsonValidationErrors(['sku']);
        $this->postJson($this->url(), ['name' => 'Ok', 'sku' => 'FOREIGN-SKU', 'price' => 1])->assertCreated();
        $this->postJson($this->url(), ['name' => 'X', 'sku' => 'X-1', 'price' => 1.5])->assertJsonValidationErrors(['price']);
    }

    public function test_variant_must_belong_to_the_product_in_the_url(): void
    {
        $other = Product::factory()->for($this->company)->create();
        $this->actingAsRole(P::OWNER);

        $this->getJson($this->url("/{$other->defaultVariant->id}"))->assertNotFound();
        $this->deleteJson($this->url("/{$other->defaultVariant->id}"))->assertNotFound();
    }

    public function test_other_company_product_variants_are_not_found(): void
    {
        $foreign = Product::factory()->create();
        $this->actingAsRole(P::OWNER);

        $this->getJson("/api/v1/products/{$foreign->id}/variants")->assertNotFound();
        $this->postJson("/api/v1/products/{$foreign->id}/variants", ['name' => 'X', 'sku' => 'X', 'price' => 1])->assertNotFound();
        $this->assertDatabaseMissing('product_variants', ['sku' => 'X']);
    }

    public function test_cashier_can_read_but_not_change_variants(): void
    {
        $this->actingAsRole(P::CASHIER);
        $default = $this->product->defaultVariant;

        $this->getJson($this->url())->assertOk();
        $this->getJson($this->url("/{$default->id}"))->assertOk()->assertJsonPath('data.sku', 'COKE-330');
        $this->postJson($this->url(), ['name' => 'X', 'sku' => 'X', 'price' => 1])->assertForbidden();
        $this->patchJson($this->url("/{$default->id}"), ['price' => 1])->assertForbidden();
        $this->deleteJson($this->url("/{$default->id}"))->assertForbidden();
    }

    public function test_search_matches_any_variant_sku_and_price_sort_uses_default_variant(): void
    {
        ProductVariant::factory()->for($this->product)->create(['sku' => 'COKE-1500', 'price' => 99000]);
        Product::factory()->for($this->company)->create(['name' => 'Water', 'sku' => 'WATER', 'price' => 5000]);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/products?q=1500')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Coke');
        $this->getJson('/api/v1/products?sort=-price')
            ->assertJsonPath('data.items.0.name', 'Coke') // 12000 (default), not 99000
            ->assertJsonPath('data.items.0.price', 12000)
            ->assertJsonPath('data.items.0.variants_count', 2);
        $this->getJson('/api/v1/products?sort=price')->assertJsonPath('data.items.0.name', 'Water');
    }
}
