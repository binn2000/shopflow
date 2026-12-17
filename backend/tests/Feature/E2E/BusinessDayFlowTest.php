<?php

namespace Tests\Feature\E2E;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

/**
 * TASK-031: one whole business day through the public API only, each step as the role that does it.
 * After every phase the money and stock invariants are checked, not just the HTTP status.
 */
class BusinessDayFlowTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Supplier $supplier;

    private ProductVariant $coke;

    private User $manager;

    private User $warehouse;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->supplier = Supplier::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['price' => 10000, 'cost_price' => 6000, 'vat_rate' => 10])->defaultVariant;
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->warehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
    }

    private function store(string $suffix = ''): string
    {
        return "/api/v1/stores/{$this->main->id}{$suffix}";
    }

    private function stock(): int
    {
        return (int) DB::table('inventories')->where('store_id', $this->main->id)->where('product_variant_id', $this->coke->id)->value('quantity');
    }

    /** The ledger must always explain the stock: Σ changes = quantity, and every row chains to the one before. */
    private function assertLedgerExplainsStock(): void
    {
        $rows = DB::table('inventory_transactions')->where('store_id', $this->main->id)
            ->where('product_variant_id', $this->coke->id)->orderBy('id')->get();
        $this->assertSame($this->stock(), (int) $rows->sum('quantity_change'));
        $running = 0;
        foreach ($rows as $row) {
            $this->assertSame($running, (int) $row->quantity_before);
            $running += (int) $row->quantity_change;
            $this->assertSame($running, (int) $row->quantity_after);
        }
    }

    private function sell(int $qty, int $cash): int
    {
        return $this->postJson($this->store('/orders'), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => 10000 * $qty,
            'payments' => [['method' => 'cash', 'amount' => $cash]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    }

    public function test_a_whole_business_day_keeps_stock_cash_and_payables_consistent(): void
    {
        // 1. Manager orders 40 cokes, warehouse receives them.
        Sanctum::actingAs($this->manager);
        $po = $this->postJson($this->store('/purchase-orders'), [
            'supplier_id' => $this->supplier->id,
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 40, 'unit_cost' => 6000]],
        ])->assertCreated()->json('data.id');
        $this->postJson($this->store("/purchase-orders/{$po}/place"))->assertOk();

        Sanctum::actingAs($this->warehouse);
        $this->postJson($this->store("/purchase-orders/{$po}/receive"), [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 40]],
        ])->assertOk()->assertJsonPath('data.status', 'received');
        $this->assertSame(40, $this->stock());

        // 2. Manager pays part of the invoice; the balance is received − paid.
        Sanctum::actingAs($this->manager);
        $paymentId = $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 100000, 'method' => 'bank_transfer', 'reference' => 'FT-1'])
            ->assertCreated()->json('data.id');
        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertOk()
            ->assertJsonPath('data.balance', 240000 - 100000);

        // 3. The cashier opens the drawer and sells; a retry with the same key never double-sells.
        Sanctum::actingAs($this->cashier);
        $shift = $this->postJson($this->store('/cash-shifts'), ['opening_float' => 200000])->assertCreated()->json('data.id');
        $first = $this->sell(5, 60000); // 50,000 + 10,000 change
        $second = $this->sell(3, 30000);
        $key = (string) Str::uuid();
        $body = ['lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 2]], 'expected_total' => 20000, 'payments' => [['method' => 'cash', 'amount' => 20000]]];
        $a = $this->postJson($this->store('/orders'), $body, ['Idempotency-Key' => $key])->assertCreated()->json('data.id');
        $this->postJson($this->store('/orders'), $body, ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('data.id', $a);
        $this->assertSame(40 - 5 - 3 - 2, $this->stock());

        // 4. Overselling is refused and changes nothing.
        $this->postJson($this->store('/orders'), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 999]],
            'expected_total' => 9990000, 'payments' => [['method' => 'cash', 'amount' => 9990000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(409);
        $this->assertSame(30, $this->stock());

        // 5. The manager cancels one order and takes one coke back from another.
        Sanctum::actingAs($this->manager);
        $this->postJson($this->store("/orders/{$second}/cancel"), ['reason' => 'Wrong order'])->assertOk();
        $itemId = $this->getJson($this->store("/orders/{$first}"))->assertOk()->json('data.items.0.id');
        $this->postJson($this->store("/orders/{$first}/returns"), [
            'lines' => [['order_item_id' => $itemId, 'quantity' => 1]], 'reason' => 'Damaged', 'refund_method' => 'cash',
        ])->assertCreated()->assertJsonPath('data.refund_amount', 10000);
        $this->assertSame(30 + 3 + 1, $this->stock());

        // 6. Drawer: 200,000 + (50,000 + 30,000 + 20,000) − 30,000 cancelled − 10,000 returned = 260,000.
        Sanctum::actingAs($this->cashier);
        $this->getJson($this->store('/cash-shifts/current'))->assertOk()->assertJsonPath('data.summary.expected_cash', 260000);
        $this->postJson($this->store("/cash-shifts/{$shift}/close"), ['counted_cash' => 255000, 'note' => 'Counted twice'])
            ->assertOk()->assertJsonPath('data.expected_cash', 260000)->assertJsonPath('data.difference', -5000);
        $this->postJson($this->store("/cash-shifts/{$shift}/close"), ['counted_cash' => 1])->assertStatus(409);

        // 7. The payment was a mistake: void it, the whole invoice is owed again; voiding twice is refused.
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$paymentId}/void", ['reason' => 'Wrong supplier'])->assertOk();
        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertOk()->assertJsonPath('data.balance', 240000);
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$paymentId}/void", ['reason' => 'Again'])->assertStatus(409);

        // 8. Invariants: ledger explains stock; every sensitive step is in the audit trail.
        $this->assertLedgerExplainsStock();
        foreach (['cash_shift.opened', 'cash_shift.closed', 'order.cancelled'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event]);
        }
        $this->assertSame(0, DB::table('audit_logs')->where('context', 'like', '%password%')->count());
    }

    public function test_every_role_only_does_its_own_part_of_the_day(): void
    {
        Sanctum::actingAs($this->cashier);
        $this->postJson($this->store('/purchase-orders'), ['supplier_id' => $this->supplier->id, 'items' => []])->assertForbidden();
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 1, 'method' => 'cash'])->assertForbidden();
        $this->getJson($this->store('/reports/sales'))->assertForbidden();

        Sanctum::actingAs($this->warehouse);
        $this->postJson($this->store('/cash-shifts'), ['opening_float' => 0])->assertForbidden();
        $this->postJson($this->store('/orders'), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]], 'expected_total' => 10000,
            'payments' => [['method' => 'cash', 'amount' => 10000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
    }
}
