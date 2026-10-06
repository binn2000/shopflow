<?php

namespace Tests\Feature\Api\V1\Inventory;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $store;

    private ProductVariant $coke;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->store = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['sku' => 'MILK'])->defaultVariant;
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->coke->id, 12)]);
    }

    private function as(string $role, ?array $stores = null): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company, $stores ?? [$this->store]));
    }

    private function url(string $suffix = '', ?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->store)->id.'/stock-adjustments'.$suffix;
    }

    private function qty(ProductVariant $v): int
    {
        return app(InventoryService::class)->quantity($this->store, $v);
    }

    public function test_warehouse_applies_a_delta_adjustment(): void
    {
        $this->as(P::WAREHOUSE);

        $res = $this->postJson($this->url(), [
            'reason' => 'opening',
            'note' => 'First day',
            'items' => [['product_variant_id' => $this->milk->id, 'quantity_change' => 30]],
        ])->assertCreated()
            ->assertJsonPath('data.reason', 'opening')
            ->assertJsonPath('data.reason_label', 'Opening stock')
            ->assertJsonPath('data.items.0.sku', 'MILK')
            ->assertJsonPath('data.items.0.quantity_change', 30)
            ->assertJsonPath('data.items.0.quantity_before', 0)
            ->assertJsonPath('data.items.0.quantity_after', 30);

        $this->assertMatchesRegularExpression('/^ADJ-\d{6}$/', $res->json('data.code'));
        $this->assertSame(30, $this->qty($this->milk));
        $this->assertDatabaseHas('inventory_transactions', [
            'product_variant_id' => $this->milk->id,
            'type' => 'adjustment_in',
            'quantity_change' => 30,
            'reference_type' => 'stock_adjustment',
            'reference_id' => $res->json('data.id'),
            'note' => 'First day',
        ]);
    }

    public function test_mixed_increase_and_decrease_lines(): void
    {
        $this->as(P::MANAGER);

        $this->postJson($this->url(), ['reason' => 'other', 'items' => [
            ['product_variant_id' => $this->coke->id, 'quantity_change' => -2],
            ['product_variant_id' => $this->milk->id, 'quantity_change' => 5],
        ]])->assertCreated()->assertJsonCount(2, 'data.items');

        $this->assertSame(10, $this->qty($this->coke));
        $this->assertSame(5, $this->qty($this->milk));
        $this->assertDatabaseHas('inventory_transactions', ['product_variant_id' => $this->coke->id, 'type' => 'adjustment_out', 'quantity_change' => -2]);
    }

    public function test_stock_count_computes_the_difference(): void
    {
        $this->as(P::WAREHOUSE);

        $this->postJson($this->url(), ['reason' => 'count', 'items' => [
            ['product_variant_id' => $this->coke->id, 'counted_quantity' => 9],  // 12 → 9
            ['product_variant_id' => $this->milk->id, 'counted_quantity' => 0],  // already 0 → dropped
        ]])->assertCreated()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.counted_quantity', 9)
            ->assertJsonPath('data.items.0.quantity_change', -3)
            ->assertJsonPath('data.items.0.quantity_after', 9);

        $this->assertSame(9, $this->qty($this->coke));
    }

    public function test_count_matching_stock_everywhere_is_rejected(): void
    {
        $this->as(P::WAREHOUSE);

        $this->postJson($this->url(), ['reason' => 'count', 'items' => [
            ['product_variant_id' => $this->coke->id, 'counted_quantity' => 12],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['items']);

        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_decrease_beyond_stock_is_refused_and_nothing_is_written(): void
    {
        $this->as(P::WAREHOUSE);

        $this->postJson($this->url(), ['reason' => 'damage', 'items' => [
            ['product_variant_id' => $this->milk->id, 'quantity_change' => 4],
            ['product_variant_id' => $this->coke->id, 'quantity_change' => -13],
        ]])->assertStatus(409)
            ->assertJsonPath('message', 'Insufficient stock.')
            ->assertJsonPath('errors.stock.0.sku', 'COKE')
            ->assertJsonPath('errors.stock.0.available', 12)
            ->assertJsonPath('errors.stock.0.requested', 13);

        $this->assertSame(12, $this->qty($this->coke));
        $this->assertSame(0, $this->qty($this->milk));
        $this->assertDatabaseCount('stock_adjustments', 0);
        $this->assertDatabaseCount('stock_adjustment_items', 0);
        $this->assertDatabaseCount('inventory_transactions', 1); // only setUp
    }

    public function test_item_validation(): void
    {
        $bag = Product::factory()->for($this->company)->create(['track_inventory' => false])->defaultVariant;
        $foreign = Product::factory()->create()->defaultVariant;
        $this->as(P::WAREHOUSE);
        $post = fn (array $items, string $reason = 'other') => $this->postJson($this->url(), ['reason' => $reason, 'items' => $items]);
        $c = $this->coke->id;

        $post([['product_variant_id' => $c, 'quantity_change' => 1, 'counted_quantity' => 1]])->assertJsonValidationErrors(['items.0.quantity_change']);
        $post([['product_variant_id' => $c]])->assertJsonValidationErrors(['items.0.quantity_change', 'items.0.counted_quantity']);
        $post([['product_variant_id' => $c, 'quantity_change' => 0]])->assertJsonValidationErrors(['items.0.quantity_change']);
        $post([['product_variant_id' => $c, 'counted_quantity' => -1]])->assertJsonValidationErrors(['items.0.counted_quantity']);
        $post([['product_variant_id' => $c, 'quantity_change' => 1], ['product_variant_id' => $c, 'quantity_change' => 2]])
            ->assertJsonValidationErrors(['items.1.product_variant_id']);
        $post([['product_variant_id' => $bag->id, 'quantity_change' => 1], ['product_variant_id' => $foreign->id, 'quantity_change' => 1]])
            ->assertJsonValidationErrors(['items.0.product_variant_id', 'items.1.product_variant_id']);
        $post([], 'other')->assertJsonValidationErrors(['items']);
        $post([['product_variant_id' => $c, 'quantity_change' => 1]], 'theft')->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_permissions_and_store_scope(): void
    {
        $other = Store::factory()->for($this->company)->create();
        $foreign = Store::factory()->create();
        $body = ['reason' => 'found', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => 1]]];

        $this->as(P::CASHIER);
        $this->postJson($this->url(), $body)->assertForbidden();
        $this->getJson($this->url())->assertOk(); // cashier has inventory.view

        $this->as(P::WAREHOUSE);
        $this->postJson($this->url('', $other), $body)->assertForbidden();
        $this->postJson($this->url('', $foreign), $body)->assertNotFound();

        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_list_and_show(): void
    {
        $other = Store::factory()->for($this->company)->create();
        $this->as(P::OWNER, []);
        $first = $this->postJson($this->url(), ['reason' => 'found', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => 1]]])->json('data.id');
        $second = $this->postJson($this->url(), ['reason' => 'loss', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => -1]]])->json('data.id');
        $elsewhere = $this->postJson($this->url('', $other), ['reason' => 'found', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => 1]]])->json('data.id');

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $second)
            ->assertJsonPath('data.items.0.items_count', 1)
            ->assertJsonPath('data.items.1.id', $first);
        $this->getJson($this->url("/{$first}"))->assertOk()->assertJsonPath('data.items.0.quantity_change', 1);
        $this->getJson($this->url("/{$elsewhere}"))->assertNotFound(); // belongs to another store
    }

    public function test_adjustments_cannot_be_edited_or_deleted(): void
    {
        $this->as(P::OWNER, []);
        $id = $this->postJson($this->url(), ['reason' => 'found', 'items' => [['product_variant_id' => $this->coke->id, 'quantity_change' => 1]]])->json('data.id');

        $this->patchJson($this->url("/{$id}"), ['reason' => 'loss'])->assertStatus(405);
        $this->deleteJson($this->url("/{$id}"))->assertStatus(405);

        $this->expectException(LogicException::class);
        StockAdjustment::findOrFail($id)->delete();
    }
}
