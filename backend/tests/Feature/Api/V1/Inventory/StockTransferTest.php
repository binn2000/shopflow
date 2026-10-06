<?php

namespace Tests\Feature\Api\V1\Inventory;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StockTransferTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['sku' => 'MILK'])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 20), new StockLine($this->milk->id, 5)]);
    }

    private function as(string $role, array $stores): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company, $stores));
    }

    private function url(Store $store, string $suffix = ''): string
    {
        return "/api/v1/stores/{$store->id}/stock-transfers{$suffix}";
    }

    private function qty(ProductVariant $v, Store $s): int
    {
        return app(InventoryService::class)->quantity($s, $v);
    }

    private function send(?array $items = null, ?Store $to = null): int
    {
        return $this->postJson($this->url($this->main), [
            'to_store_id' => ($to ?? $this->branch)->id,
            'note' => 'Weekly restock',
            'items' => $items ?? [
                ['product_variant_id' => $this->coke->id, 'quantity' => 8],
                ['product_variant_id' => $this->milk->id, 'quantity' => 5],
            ],
        ])->assertCreated()->json('data.id');
    }

    public function test_sending_moves_stock_out_of_the_source_into_transit(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);

        $res = $this->postJson($this->url($this->main), [
            'to_store_id' => $this->branch->id,
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 8]],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'in_transit')
            ->assertJsonPath('data.from_store.name', 'Main')
            ->assertJsonPath('data.to_store.name', 'Branch')
            ->assertJsonPath('data.items.0.quantity_sent', 8)
            ->assertJsonPath('data.items.0.quantity_received', null);

        $this->assertMatchesRegularExpression('/^TRF-\d{6}$/', $res->json('data.code'));
        $this->assertSame(12, $this->qty($this->coke, $this->main));
        $this->assertSame(0, $this->qty($this->coke, $this->branch)); // not there until received
        $this->assertDatabaseHas('inventory_transactions', [
            'store_id' => $this->main->id, 'type' => 'transfer_out', 'quantity_change' => -8,
            'reference_type' => 'stock_transfer', 'reference_id' => $res->json('data.id'),
        ]);
    }

    public function test_sending_more_than_available_is_refused_and_nothing_is_created(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);

        $this->postJson($this->url($this->main), ['to_store_id' => $this->branch->id, 'items' => [
            ['product_variant_id' => $this->coke->id, 'quantity' => 1],
            ['product_variant_id' => $this->milk->id, 'quantity' => 6],
        ]])->assertStatus(409)->assertJsonPath('errors.stock.0.sku', 'MILK');

        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertSame(20, $this->qty($this->coke, $this->main));
    }

    public function test_send_validation(): void
    {
        $inactive = Store::factory()->for($this->company)->create(['is_active' => false]);
        $foreign = Store::factory()->create();
        $bag = Product::factory()->for($this->company)->create(['track_inventory' => false])->defaultVariant;
        $this->as(P::WAREHOUSE, [$this->main]);
        $post = fn (int $to, array $items) => $this->postJson($this->url($this->main), ['to_store_id' => $to, 'items' => $items]);
        $ok = [['product_variant_id' => $this->coke->id, 'quantity' => 1]];

        $post($this->main->id, $ok)->assertJsonValidationErrors(['to_store_id']);   // same store
        $post($foreign->id, $ok)->assertJsonValidationErrors(['to_store_id']);      // other company
        $post($inactive->id, $ok)->assertJsonValidationErrors(['to_store_id']);
        $post($this->branch->id, [['product_variant_id' => $bag->id, 'quantity' => 1]])->assertJsonValidationErrors(['items.0.product_variant_id']);
        $post($this->branch->id, [['product_variant_id' => $this->coke->id, 'quantity' => 0]])->assertJsonValidationErrors(['items.0.quantity']);
        $post($this->branch->id, [...$ok, ...$ok])->assertJsonValidationErrors(['items.1.product_variant_id']);
        $post($this->branch->id, [])->assertJsonValidationErrors(['items']);

        $this->assertDatabaseCount('stock_transfers', 0);
    }

    public function test_destination_receives_everything_by_default(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);
        $id = $this->send();

        $this->as(P::WAREHOUSE, [$this->branch]);
        $this->postJson($this->url($this->branch, "/{$id}/receive"), [])
            ->assertOk()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.items.0.quantity_received', 8)
            ->assertJsonPath('data.items.0.shortage', 0);

        $this->assertSame(8, $this->qty($this->coke, $this->branch));
        $this->assertSame(5, $this->qty($this->milk, $this->branch));
        $this->assertSame(12, $this->qty($this->coke, $this->main));
        $this->assertDatabaseHas('inventory_transactions', [
            'store_id' => $this->branch->id, 'type' => 'transfer_in', 'quantity_change' => 8, 'reference_id' => $id,
        ]);
    }

    public function test_partial_receipt_records_the_shortage(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);
        $id = $this->send();

        $this->as(P::MANAGER, [$this->branch]);
        $this->postJson($this->url($this->branch, "/{$id}/receive"), [
            'note' => '2 cans dented, milk missing',
            'items' => [
                ['product_variant_id' => $this->coke->id, 'quantity_received' => 6],
                ['product_variant_id' => $this->milk->id, 'quantity_received' => 0],
            ],
        ])->assertOk()
            ->assertJsonPath('data.receive_note', '2 cans dented, milk missing')
            ->assertJsonPath('data.items.0.shortage', 2)
            ->assertJsonPath('data.items.1.shortage', 5);

        $this->assertSame(6, $this->qty($this->coke, $this->branch));
        $this->assertSame(0, $this->qty($this->milk, $this->branch));
        $this->assertSame(12, $this->qty($this->coke, $this->main)); // shortfall is not refunded to the source
        $this->assertSame(0, $this->qty($this->milk, $this->main));
    }

    public function test_receive_validation(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);
        $id = $this->send([['product_variant_id' => $this->coke->id, 'quantity' => 8]]);

        $this->as(P::WAREHOUSE, [$this->branch]);
        $url = $this->url($this->branch, "/{$id}/receive");
        $this->postJson($url, ['items' => [['product_variant_id' => $this->coke->id, 'quantity_received' => 9]]])->assertJsonValidationErrors(['items']);
        $this->postJson($url, ['items' => [['product_variant_id' => $this->milk->id, 'quantity_received' => 1]]])->assertJsonValidationErrors(['items']);
        $this->postJson($url, ['items' => [['product_variant_id' => $this->coke->id, 'quantity_received' => -1]]])->assertJsonValidationErrors(['items.0.quantity_received']);

        $this->assertSame('in_transit', StockTransfer::find($id)->status->value);
        $this->assertSame(0, $this->qty($this->coke, $this->branch));
    }

    public function test_state_machine_rejects_second_receive_and_late_cancel(): void
    {
        $this->as(P::OWNER, []);
        $received = $this->send();
        $this->postJson($this->url($this->branch, "/{$received}/receive"))->assertOk();
        $this->postJson($this->url($this->branch, "/{$received}/receive"))->assertStatus(409)
            ->assertJsonPath('message', 'This transfer is already received.');
        $this->postJson($this->url($this->main, "/{$received}/cancel"))->assertStatus(409);
        $this->assertSame(8, $this->qty($this->coke, $this->branch)); // not doubled
    }

    public function test_cancel_returns_stock_to_the_source(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);
        $id = $this->send();
        $this->assertSame(12, $this->qty($this->coke, $this->main));

        $this->postJson($this->url($this->main, "/{$id}/cancel"), ['note' => 'Truck broke down'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(20, $this->qty($this->coke, $this->main));
        $this->assertSame(5, $this->qty($this->milk, $this->main));
        $this->assertSame(0, $this->qty($this->coke, $this->branch));
        $this->as(P::OWNER, []); // has access to the destination
        $this->postJson($this->url($this->branch, "/{$id}/receive"))->assertStatus(409);
    }

    public function test_only_the_right_side_can_receive_or_cancel(): void
    {
        $this->as(P::WAREHOUSE, [$this->main]);
        $id = $this->send();

        // Source-store user cannot receive (neither via the source URL nor the destination URL).
        $this->postJson($this->url($this->main, "/{$id}/receive"))->assertForbidden();
        $this->postJson($this->url($this->branch, "/{$id}/receive"))->assertForbidden(); // store.access

        // Destination-store user cannot cancel.
        $this->as(P::WAREHOUSE, [$this->branch]);
        $this->postJson($this->url($this->branch, "/{$id}/cancel"))->assertForbidden();

        // Cashier at the destination lacks inventory.adjust.
        $this->as(P::CASHIER, [$this->branch]);
        $this->postJson($this->url($this->branch, "/{$id}/receive"))->assertForbidden();
        $this->getJson($this->url($this->branch, "/{$id}"))->assertOk(); // but can view

        $this->assertSame('in_transit', StockTransfer::find($id)->status->value);
    }

    public function test_transfer_of_unrelated_store_is_not_found(): void
    {
        $third = Store::factory()->for($this->company)->create();
        $this->as(P::OWNER, []);
        $id = $this->send();

        $this->getJson($this->url($third, "/{$id}"))->assertNotFound();
        $this->postJson($this->url($third, "/{$id}/receive"))->assertNotFound();
        $this->postJson($this->url($third, "/{$id}/cancel"))->assertNotFound();
    }

    public function test_list_by_direction_and_status(): void
    {
        $this->as(P::OWNER, []);
        $out = $this->send([['product_variant_id' => $this->coke->id, 'quantity' => 1]]);
        $this->postJson($this->url($this->branch, "/{$out}/receive"))->assertOk();
        app(InventoryService::class)->move($this->branch, T::Purchase, [new StockLine($this->milk->id, 3)]);
        $back = $this->postJson($this->url($this->branch), ['to_store_id' => $this->main->id, 'items' => [['product_variant_id' => $this->milk->id, 'quantity' => 3]]])
            ->assertCreated()->json('data.id');

        $this->getJson($this->url($this->main))->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.0.id', $back);
        $this->getJson($this->url($this->main, '?direction=outgoing'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $out);
        $this->getJson($this->url($this->main, '?direction=incoming'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.items_count', 1);
        $this->getJson($this->url($this->main, '?status=in_transit'))->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $back);
        $this->getJson($this->url($this->main, '?direction=sideways'))->assertJsonValidationErrors(['direction']);
    }

    public function test_destinations_lists_other_active_company_stores(): void
    {
        Store::factory()->for($this->company)->create(['name' => 'Closed', 'is_active' => false]);
        Store::factory()->create(['name' => 'Foreign']);
        $this->as(P::WAREHOUSE, [$this->main]); // not assigned to Branch, may still send there

        $this->getJson("/api/v1/stores/{$this->main->id}/transfer-destinations")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Branch');

        $this->as(P::CASHIER, [$this->main]);
        $this->getJson("/api/v1/stores/{$this->main->id}/transfer-destinations")->assertForbidden();
    }
}
