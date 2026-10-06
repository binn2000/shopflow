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

class BarcodeTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private const EAN13 = '8934588012112';

    private const EAN13_B = '8934588063053';

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company));
    }

    public function test_product_barcode_is_stored_on_the_default_variant(): void
    {
        $this->actingAsRole(P::OWNER);

        $id = $this->postJson('/api/v1/products', ['name' => 'Milk', 'sku' => 'MILK', 'price' => 8000, 'barcode' => self::EAN13])
            ->assertCreated()
            ->assertJsonPath('data.barcode', self::EAN13)
            ->assertJsonPath('data.variants.0.barcode', self::EAN13)
            ->json('data.id');

        $this->patchJson("/api/v1/products/{$id}", ['barcode' => null])->assertOk()->assertJsonPath('data.barcode', null);
        $this->assertDatabaseHas('product_variants', ['product_id' => $id, 'barcode' => null, 'is_default' => true]);
    }

    public function test_barcode_format_and_check_digit_are_validated(): void
    {
        $this->actingAsRole(P::OWNER);
        $make = fn (string $sku, string $barcode) => $this->postJson('/api/v1/products', [
            'name' => 'X', 'sku' => $sku, 'price' => 1, 'barcode' => $barcode,
        ]);

        $make('A', '8934588012113')->assertUnprocessable()
            ->assertJsonPath('errors.barcode.0', 'The barcode has an invalid EAN/UPC check digit.');
        $make('B', 'has space')->assertJsonValidationErrors(['barcode']);
        $make('C', str_repeat('9', 65))->assertJsonValidationErrors(['barcode']);
        $make('D', 'INT-0001')->assertCreated(); // internal code: letters allowed
        $make('E', '12345')->assertCreated(); // short numeric internal code: no check digit
        $make('F', '036000291452')->assertCreated(); // valid UPC-A
    }

    public function test_barcode_is_unique_per_company_across_variants(): void
    {
        $product = Product::factory()->for($this->company)->create(['barcode' => self::EAN13]);
        Product::factory()->create(['barcode' => self::EAN13_B]); // other company
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/products', ['name' => 'Dup', 'sku' => 'DUP', 'price' => 1, 'barcode' => self::EAN13])
            ->assertJsonValidationErrors(['barcode']);
        $this->postJson("/api/v1/products/{$product->id}/variants", ['name' => 'Dup', 'sku' => 'DUP2', 'price' => 1, 'barcode' => self::EAN13])
            ->assertJsonValidationErrors(['barcode']);
        $this->patchJson("/api/v1/products/{$product->id}", ['barcode' => self::EAN13])->assertOk(); // own code
        $this->postJson('/api/v1/products', ['name' => 'Ok', 'sku' => 'OK', 'price' => 1, 'barcode' => self::EAN13_B])
            ->assertCreated();
    }

    public function test_many_variants_may_have_no_barcode(): void
    {
        $product = Product::factory()->for($this->company)->create();
        $this->actingAsRole(P::OWNER);

        $this->postJson("/api/v1/products/{$product->id}/variants", ['name' => 'A', 'sku' => 'NB-A', 'price' => 1])->assertCreated();
        $this->postJson("/api/v1/products/{$product->id}/variants", ['name' => 'B', 'sku' => 'NB-B', 'price' => 1, 'barcode' => null])->assertCreated();
    }

    public function test_product_search_matches_exact_barcode(): void
    {
        Product::factory()->for($this->company)->create(['name' => 'Milk', 'barcode' => self::EAN13]);
        Product::factory()->for($this->company)->create(['name' => 'Tea']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/products?q='.self::EAN13)->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Milk');
    }

    public function test_lookup_by_barcode_then_sku(): void
    {
        $milk = Product::factory()->for($this->company)->create(['name' => 'Milk', 'sku' => 'MILK-180', 'barcode' => self::EAN13, 'price' => 8000]);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/variants/lookup?code='.self::EAN13)
            ->assertOk()
            ->assertJsonPath('data.sku', 'MILK-180')
            ->assertJsonPath('data.price', 8000)
            ->assertJsonPath('data.product.id', $milk->id)
            ->assertJsonPath('data.product.name', 'Milk')
            ->assertJsonPath('data.product.track_inventory', true);

        $this->getJson('/api/v1/variants/lookup?code=milk-180')->assertOk()->assertJsonPath('data.barcode', self::EAN13); // SKU, case-insensitive
        $this->getJson('/api/v1/variants/lookup?code=%20MILK-180%20')->assertOk(); // trimmed
    }

    public function test_barcode_match_wins_over_sku_match(): void
    {
        Product::factory()->for($this->company)->create(['name' => 'By SKU', 'sku' => 'X123']);
        Product::factory()->for($this->company)->create(['name' => 'By barcode', 'sku' => 'OTHER', 'barcode' => 'X123']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/variants/lookup?code=X123')->assertJsonPath('data.product.name', 'By barcode');
    }

    public function test_lookup_ignores_unsellable_and_foreign_items(): void
    {
        $inactiveProduct = Product::factory()->for($this->company)->create(['barcode' => '96385074', 'is_active' => false]);
        $deleted = Product::factory()->for($this->company)->create(['barcode' => '036000291452']);
        $deleted->delete();
        $withInactiveVariant = Product::factory()->for($this->company)->create();
        ProductVariant::factory()->for($withInactiveVariant)->create(['barcode' => 'OFF-1', 'is_active' => false]);
        Product::factory()->create(['barcode' => self::EAN13_B]); // other company
        $this->actingAsRole(P::CASHIER);

        foreach (['96385074', '036000291452', 'OFF-1', self::EAN13_B, 'NOPE'] as $code) {
            $this->getJson("/api/v1/variants/lookup?code={$code}")
                ->assertNotFound()
                ->assertJson(['success' => false, 'message' => 'Resource not found.']);
        }
        $this->assertNotNull($inactiveProduct->id);
    }

    public function test_lookup_validation_and_auth(): void
    {
        $this->getJson('/api/v1/variants/lookup?code=X')->assertUnauthorized();

        $this->actingAsRole(P::WAREHOUSE);
        $this->getJson('/api/v1/variants/lookup')->assertUnprocessable()->assertJsonValidationErrors(['code']);
    }
}
