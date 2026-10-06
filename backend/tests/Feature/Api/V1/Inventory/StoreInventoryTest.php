<?php

namespace Tests\Feature\Api\V1\Inventory;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StoreInventoryTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $store;

    private Store $otherStore;

    private ProductVariant $coke;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->store = Store::factory()->for($this->company)->create();
        $this->otherStore = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE', 'barcode' => '8930000000019'])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['name' => 'Milk', 'sku' => 'MILK'])->defaultVariant;
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->coke->id, 12)]);
    }

    private function as(string $role, array $stores = []): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company, $stores ?: [$this->store]));
    }

    private function url(string $suffix = '', ?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->store)->id.'/'.$suffix;
    }

    public function test_cashier_sees_stock_of_assigned_store_including_zero_rows(): void
    {
        Product::factory()->for($this->company)->create(['name' => 'Bag', 'track_inventory' => false]);
        Product::factory()->for($this->company)->create(['name' => 'Gone'])->delete();
        Product::factory()->create(['name' => 'Foreign']);
        $this->as(P::CASHIER);

        $this->getJson($this->url('inventory'))
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.product_name', 'Coke')
            ->assertJsonPath('data.items.0.quantity', 12)
            ->assertJsonPath('data.items.0.sku', 'COKE')
            ->assertJsonPath('data.items.1.product_name', 'Milk')
            ->assertJsonPath('data.items.1.quantity', 0)
            ->assertJsonPath('data.items.1.is_low', false);
    }

    public function test_filters(): void
    {
        $this->as(P::MANAGER);
        $this->patchJson($this->url("inventory/{$this->coke->id}"), ['low_stock_threshold' => 20])->assertOk();

        $this->getJson($this->url('inventory?q=8930000000019'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.sku', 'COKE');
        $this->getJson($this->url('inventory?q=mil'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.sku', 'MILK');
        $this->getJson($this->url('inventory?low_stock=1'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.is_low', true);
        $this->getJson($this->url('inventory?in_stock=1'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.sku', 'COKE');
        $this->getJson($this->url('inventory?in_stock=0'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.sku', 'MILK');
    }

    public function test_show_single_level_and_404_for_foreign_or_untracked(): void
    {
        $bag = Product::factory()->for($this->company)->create(['track_inventory' => false])->defaultVariant;
        $foreign = Product::factory()->create()->defaultVariant;
        $this->as(P::WAREHOUSE);

        $this->getJson($this->url("inventory/{$this->coke->id}"))->assertOk()->assertJsonPath('data.quantity', 12);
        $this->getJson($this->url("inventory/{$bag->id}"))->assertNotFound();
        $this->getJson($this->url("inventory/{$foreign->id}"))->assertNotFound();
    }

    public function test_threshold_update_needs_inventory_adjust_and_never_changes_quantity(): void
    {
        $this->as(P::CASHIER);
        $this->patchJson($this->url("inventory/{$this->milk->id}"), ['low_stock_threshold' => 5])->assertForbidden();

        $this->as(P::WAREHOUSE);
        $this->patchJson($this->url("inventory/{$this->milk->id}"), ['low_stock_threshold' => 5, 'quantity' => 999])
            ->assertOk()
            ->assertJsonPath('data.low_stock_threshold', 5)
            ->assertJsonPath('data.quantity', 0)
            ->assertJsonPath('data.is_low', true);
        $this->patchJson($this->url("inventory/{$this->milk->id}"), ['low_stock_threshold' => -1])->assertJsonValidationErrors(['low_stock_threshold']);
        $this->patchJson($this->url("inventory/{$this->milk->id}"), [])->assertJsonValidationErrors(['low_stock_threshold']);
        $this->patchJson($this->url("inventory/{$this->milk->id}"), ['low_stock_threshold' => null])->assertOk()->assertJsonPath('data.is_low', false);

        $this->assertDatabaseCount('inventory_transactions', 1); // only the setUp purchase
    }

    public function test_ledger_lists_newest_first_with_filters(): void
    {
        $service = app(InventoryService::class);
        $service->move($this->store, T::Sale, [new StockLine($this->coke->id, 2)]);
        $service->move($this->store, T::Purchase, [new StockLine($this->milk->id, 5)]);
        $service->move($this->otherStore, T::Purchase, [new StockLine($this->milk->id, 7)]);
        $this->as(P::CASHIER);

        $this->getJson($this->url('inventory-transactions'))
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.type', 'purchase')
            ->assertJsonPath('data.items.0.product_variant.sku', 'MILK')
            ->assertJsonPath('data.items.1.type', 'sale')
            ->assertJsonPath('data.items.1.quantity_change', -2)
            ->assertJsonPath('data.items.1.quantity_before', 12)
            ->assertJsonPath('data.items.1.quantity_after', 10);
        $this->getJson($this->url("inventory-transactions?product_variant_id={$this->coke->id}"))->assertJsonCount(2, 'data.items');
        $this->getJson($this->url('inventory-transactions?type=sale'))->assertJsonCount(1, 'data.items');
        $this->getJson($this->url('inventory-transactions?type=bogus'))->assertJsonValidationErrors(['type']);
        $this->getJson($this->url('inventory-transactions?from=2000-01-01&to=2000-01-02'))->assertJsonCount(0, 'data.items');
    }

    public function test_store_scope_is_enforced(): void
    {
        $foreignStore = Store::factory()->create();
        $this->as(P::CASHIER); // assigned to $this->store only

        $this->getJson($this->url('inventory', $this->otherStore))->assertForbidden();
        $this->getJson($this->url('inventory-transactions', $this->otherStore))->assertForbidden();
        $this->getJson($this->url('inventory', $foreignStore))->assertNotFound();
    }

    public function test_owner_sees_every_store_of_the_company(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->getJson($this->url('inventory', $this->otherStore))->assertOk()->assertJsonPath('data.items.0.quantity', 0);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson($this->url('inventory'))->assertUnauthorized();
    }
}
