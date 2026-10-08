<?php

namespace Tests\Feature\Api\V1\Purchasing;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private Supplier $supplier;

    private ProductVariant $coke; // cost 7,000, stock 5

    private ProductVariant $milk; // no cost yet

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'cost_price' => 7000])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['sku' => 'MILK'])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 5)]);
    }

    private function as(string $role, ?array $stores = null): void
    {
        Sanctum::actingAs($this->userWithRole($role, $this->company, $stores ?? [$this->main]));
    }

    private function url(string $suffix = '', ?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->main)->id.'/purchase-orders'.$suffix;
    }

    private function createDraft(): TestResponse
    {
        return $this->postJson($this->url(), [
            'supplier_id' => $this->supplier->id,
            'expected_at' => '2026-10-15',
            'note' => 'Weekly order',
            'items' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 24, 'unit_cost' => 7200],
                ['product_variant_id' => $this->milk->id, 'quantity' => 10, 'unit_cost' => 15000],
            ],
        ]);
    }

    /** Draft created and placed by a manager; returns its id. */
    private function orderedPo(): int
    {
        $this->as(P::MANAGER);
        $id = $this->createDraft()->assertCreated()->json('data.id');
        $this->postJson($this->url("/{$id}/place"))->assertOk();

        return $id;
    }

    private function qty(ProductVariant $v, ?Store $s = null): int
    {
        return app(InventoryService::class)->quantity($s ?? $this->main, $v);
    }

    public function test_manager_creates_a_draft_without_touching_stock(): void
    {
        $this->as(P::MANAGER);

        $res = $this->createDraft()
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.supplier.name', 'Coca-Cola VN')
            ->assertJsonPath('data.expected_at', '2026-10-15')
            ->assertJsonPath('data.total', 24 * 7200 + 10 * 15000)
            ->assertJsonPath('data.items.0.sku', 'COKE')
            ->assertJsonPath('data.items.0.remaining', 24)
            ->assertJsonPath('data.items.1.line_total', 150000);

        $this->assertMatchesRegularExpression('/^PO-\d{6}$/', $res->json('data.code'));
        $this->assertSame(5, $this->qty($this->coke));
    }

    public function test_draft_can_be_edited_until_placed(): void
    {
        $this->as(P::MANAGER);
        $id = $this->createDraft()->json('data.id');
        $other = Supplier::factory()->for($this->company)->create();

        $this->patchJson($this->url("/{$id}"), [
            'supplier_id' => $other->id,
            'items' => [['product_variant_id' => $this->milk->id, 'quantity' => 3, 'unit_cost' => 14000]],
        ])->assertOk()
            ->assertJsonPath('data.supplier.id', $other->id)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.total', 42000);

        $this->postJson($this->url("/{$id}/place"))->assertOk()->assertJsonPath('data.status', 'ordered');
        $this->patchJson($this->url("/{$id}"), ['note' => 'late'])->assertStatus(409);
        $this->postJson($this->url("/{$id}/place"))->assertStatus(409);
    }

    public function test_lines_and_supplier_are_validated(): void
    {
        $this->as(P::MANAGER);
        $untracked = Product::factory()->for($this->company)->create(['track_inventory' => false])->defaultVariant;
        $foreignVariant = Product::factory()->create()->defaultVariant;
        $inactiveSupplier = Supplier::factory()->for($this->company)->create(['is_active' => false]);
        $foreignSupplier = Supplier::factory()->create();

        $this->postJson($this->url(), [
            'supplier_id' => $this->supplier->id,
            'items' => [
                ['product_variant_id' => $untracked->id, 'quantity' => 1, 'unit_cost' => 1],
                ['product_variant_id' => $foreignVariant->id, 'quantity' => 1, 'unit_cost' => 1],
            ],
        ])->assertJsonValidationErrors(['items.0.product_variant_id', 'items.1.product_variant_id']);

        foreach ([$inactiveSupplier->id, $foreignSupplier->id] as $supplierId) {
            $this->postJson($this->url(), [
                'supplier_id' => $supplierId,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1, 'unit_cost' => 1]],
            ])->assertJsonValidationErrors(['supplier_id']);
        }

        $this->postJson($this->url(), [
            'supplier_id' => $this->supplier->id,
            'items' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 0, 'unit_cost' => 1.5],
                ['product_variant_id' => $this->coke->id, 'quantity' => 1, 'unit_cost' => 1],
            ],
        ])->assertJsonValidationErrors(['items.0.quantity', 'items.0.unit_cost', 'items.1.product_variant_id']);
        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_partial_then_full_receipts_add_stock_and_update_cost(): void
    {
        $id = $this->orderedPo();
        $this->as(P::WAREHOUSE);

        // First delivery: 10 cokes at the agreed price, 4 milk at an invoice price.
        $this->postJson($this->url("/{$id}/receive"), [
            'note' => 'Truck 1',
            'items' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 10],
                ['product_variant_id' => $this->milk->id, 'quantity' => 4, 'unit_cost' => 14500],
            ],
        ])->assertOk()
            ->assertJsonPath('data.status', 'partially_received')
            ->assertJsonPath('data.items.0.quantity_received', 10)
            ->assertJsonPath('data.items.0.remaining', 14)
            ->assertJsonPath('data.receipts.0.total', 10 * 7200 + 4 * 14500)
            ->assertJsonPath('data.receipts.0.items.1.unit_cost', 14500);

        $this->assertSame(15, $this->qty($this->coke));
        $this->assertSame(4, $this->qty($this->milk));
        $this->assertSame(7200, $this->coke->fresh()->cost_price);
        $this->assertSame(14500, $this->milk->fresh()->cost_price);
        $receipt = GoodsReceipt::firstOrFail();
        $this->assertMatchesRegularExpression('/^GRN-\d{6}$/', $receipt->code);
        $this->assertDatabaseHas('inventory_transactions', [
            'store_id' => $this->main->id, 'product_variant_id' => $this->coke->id, 'type' => 'purchase',
            'quantity_change' => 10, 'reference_type' => 'goods_receipt', 'reference_id' => $receipt->id,
        ]);

        // Second delivery completes the order.
        $this->postJson($this->url("/{$id}/receive"), ['items' => [
            ['product_variant_id' => $this->coke->id, 'quantity' => 14, 'unit_cost' => 7100],
            ['product_variant_id' => $this->milk->id, 'quantity' => 6],
        ]])->assertOk()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonCount(2, 'data.receipts');

        $this->assertSame(29, $this->qty($this->coke));
        $this->assertSame(7100, $this->coke->fresh()->cost_price); // latest price
        $this->assertSame(15000, $this->milk->fresh()->cost_price); // agreed price used

        $this->postJson($this->url("/{$id}/receive"), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]]])
            ->assertStatus(409);
    }

    public function test_cannot_over_receive_or_receive_unknown_lines_or_drafts(): void
    {
        $id = $this->orderedPo();
        $this->as(P::WAREHOUSE);
        $other = Product::factory()->for($this->company)->create()->defaultVariant;

        $this->postJson($this->url("/{$id}/receive"), ['items' => [
            ['product_variant_id' => $this->coke->id, 'quantity' => 25],
            ['product_variant_id' => $other->id, 'quantity' => 1],
        ]])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.quantity' => 'Only 24 left to receive.',
                'items.1.product_variant_id' => 'This item is not on the purchase order.',
            ]);
        $this->assertSame(5, $this->qty($this->coke));
        $this->assertSame(0, GoodsReceipt::count());

        $this->as(P::MANAGER);
        $draft = $this->createDraft()->json('data.id');
        $this->as(P::WAREHOUSE);
        $this->postJson($this->url("/{$draft}/receive"), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]]])
            ->assertStatus(409);
    }

    public function test_cancel_only_before_receiving_and_close_after(): void
    {
        $this->as(P::MANAGER);
        $draft = $this->createDraft()->json('data.id');
        $this->postJson($this->url("/{$draft}/cancel"))->assertJsonValidationErrors(['reason']);
        $this->postJson($this->url("/{$draft}/cancel"), ['reason' => 'Duplicate'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.status_reason', 'Duplicate');

        $id = $this->orderedPo();
        $this->postJson($this->url("/{$id}/close"), ['reason' => 'x'])->assertStatus(409); // nothing received yet
        $this->postJson($this->url("/{$id}/receive"), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 4]]])->assertOk();
        $this->postJson($this->url("/{$id}/cancel"), ['reason' => 'x'])->assertStatus(409);
        $this->postJson($this->url("/{$id}/close"), ['reason' => 'Supplier out of milk'])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->postJson($this->url("/{$id}/receive"), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]]])
            ->assertStatus(409);
        $this->assertSame(9, $this->qty($this->coke)); // received stock stays
    }

    public function test_list_filters_and_store_scope(): void
    {
        $open = $this->orderedPo();
        $draft = $this->createDraft()->json('data.id');
        $this->postJson($this->url('', $this->branch), [])->assertForbidden(); // manager not assigned

        $this->getJson($this->url())->assertJsonPath('data.meta.total', 2)->assertJsonPath('data.items.0.items_count', 2);
        $this->getJson($this->url('?open=1'))->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $open);
        $this->getJson($this->url('?status=draft'))->assertJsonPath('data.items.0.id', $draft);
        $this->getJson($this->url('?q=coca'))->assertJsonPath('data.meta.total', 2);

        $this->as(P::MANAGER, [$this->main, $this->branch]);
        $this->getJson($this->url("/{$open}", $this->branch))->assertNotFound();
        $this->getJson($this->url('', Store::factory()->create()))->assertNotFound(); // other company
    }

    public function test_role_permissions(): void
    {
        $id = $this->orderedPo();

        $this->as(P::WAREHOUSE);
        $this->getJson($this->url())->assertOk();
        $this->createDraft()->assertForbidden();
        $this->postJson($this->url("/{$id}/cancel"), ['reason' => 'x'])->assertForbidden();

        $this->as(P::CASHIER);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url("/{$id}/receive"), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]]])
            ->assertForbidden();
    }

    public function test_purchase_orders_cannot_be_deleted(): void
    {
        $id = $this->orderedPo();

        $this->expectException(\LogicException::class);
        PurchaseOrder::find($id)->delete();
    }
}
