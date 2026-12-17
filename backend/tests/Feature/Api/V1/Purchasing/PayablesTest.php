<?php

namespace Tests\Feature\Api\V1\Purchasing;

use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\InventoryTransactionType as T;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class PayablesTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Supplier $supplier;

    private ProductVariant $coke;

    private User $owner;

    private PurchaseOrder $po; // 10 coke at 7,000, 8 received (56,000 owed)

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
        $this->owner = $this->userWithRole(P::OWNER, $this->company, [$this->main]);

        $this->po = app(CreatePurchaseOrder::class)->execute($this->main, $this->supplier, $this->owner, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 10, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($this->po, $this->owner);
        app(ReceivePurchaseOrder::class)->execute($this->po, $this->owner, [['product_variant_id' => $this->coke->id, 'quantity' => 8]]);
    }

    private function stock(): int
    {
        return app(InventoryService::class)->quantity($this->main, $this->coke);
    }

    private function returnUrl(): string
    {
        return "/api/v1/stores/{$this->main->id}/purchase-orders/{$this->po->id}/returns";
    }

    public function test_the_balance_is_received_minus_returned_minus_paid(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")
            ->assertOk()
            ->assertJsonPath('data.received', 56000)
            ->assertJsonPath('data.balance', 56000)
            ->assertJsonPath('data.ledger.0.type', 'goods_receipt');

        $this->postJson($returnUrl = $this->returnUrl(), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 2]], 'reason' => 'Damaged'])
            ->assertCreated()
            ->assertJsonPath('data.total', 14000)
            ->assertJsonPath('data.items.0.unit_cost', 7000);
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 20000, 'method' => 'bank_transfer', 'reference' => 'FT1'])
            ->assertCreated()->assertJsonPath('data.amount', 20000);

        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")
            ->assertOk()
            ->assertJsonPath('data.returned', 14000)
            ->assertJsonPath('data.paid', 20000)
            ->assertJsonPath('data.balance', 22000)
            ->assertJsonCount(3, 'data.ledger');

        $this->getJson('/api/v1/payables')
            ->assertOk()
            ->assertJsonPath('data.total_owed', 22000)
            ->assertJsonPath('data.suppliers.0.supplier.name', 'Coca-Cola VN');
        $this->assertNotEmpty($returnUrl);
    }

    public function test_a_return_takes_stock_out_and_is_capped_by_what_was_received(): void
    {
        Sanctum::actingAs($this->owner);
        $this->assertSame(8, $this->stock());

        $this->postJson($this->returnUrl(), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 3]], 'reason' => 'Expired'])->assertCreated();
        $this->assertSame(5, $this->stock());
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'purchase_return', 'quantity_change' => -3, 'reference_type' => 'supplier_return']);
        $this->assertSame(3, $this->po->items()->first()->quantity_returned);

        // 8 received, 3 sent back: at most 5 more.
        $this->postJson($this->returnUrl(), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 6]], 'reason' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);
        // Not on the order.
        $other = Product::factory()->for($this->company)->create()->defaultVariant;
        $this->postJson($this->returnUrl(), ['items' => [['product_variant_id' => $other->id, 'quantity' => 1]], 'reason' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.product_variant_id']);
        $this->assertSame(5, $this->stock());

        $this->getJson("/api/v1/stores/{$this->main->id}/purchase-orders/{$this->po->id}")
            ->assertJsonPath('data.items.0.quantity_returned', 3)
            ->assertJsonPath('data.items.0.returnable', 5)
            ->assertJsonPath('data.supplier_returns.0.total', 21000);
        $this->getJson("/api/v1/stores/{$this->main->id}/supplier-returns")->assertJsonPath('data.meta.total', 1);
    }

    public function test_a_return_is_refused_when_the_goods_are_no_longer_in_stock(): void
    {
        Sanctum::actingAs($this->owner);
        app(InventoryService::class)->move($this->main, T::Sale, [new StockLine($this->coke->id, 7)]); // 1 left

        $this->postJson($this->returnUrl(), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 2]], 'reason' => 'x'])->assertStatus(409);

        $this->assertSame(1, $this->stock());
        $this->assertSame(0, $this->po->items()->first()->quantity_returned);
        $this->assertDatabaseCount('supplier_returns', 0);
    }

    public function test_payments_cannot_exceed_what_is_owed(): void
    {
        Sanctum::actingAs($this->owner);
        $url = "/api/v1/suppliers/{$this->supplier->id}/payments";

        $this->postJson($url, ['amount' => 56001, 'method' => 'cash'])->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson($url, ['amount' => 30000, 'method' => 'cash', 'purchase_order_id' => $this->po->id])->assertCreated();
        // 26,000 are still owed on the order and in total.
        $this->postJson($url, ['amount' => 26001, 'method' => 'cash', 'purchase_order_id' => $this->po->id])->assertStatus(422);
        $this->postJson($url, ['amount' => 26000, 'method' => 'cash', 'purchase_order_id' => $this->po->id])->assertCreated();
        $this->postJson($url, ['amount' => 1, 'method' => 'cash'])->assertStatus(422); // nothing left

        $this->postJson($url, ['amount' => 0, 'method' => 'card'])->assertStatus(422)->assertJsonValidationErrors(['amount', 'method']);
        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertJsonPath('data.balance', 0);
        $this->getJson('/api/v1/payables?owing=1')->assertJsonPath('data.suppliers', []);
    }

    public function test_a_payment_must_name_an_order_of_the_same_supplier(): void
    {
        $other = Supplier::factory()->for($this->company)->create();
        $otherPo = app(CreatePurchaseOrder::class)->execute($this->main, $other, $this->owner, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 5, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($otherPo, $this->owner);
        app(ReceivePurchaseOrder::class)->execute($otherPo, $this->owner, [['product_variant_id' => $this->coke->id, 'quantity' => 5]]);
        Sanctum::actingAs($this->owner);

        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 1000, 'method' => 'cash', 'purchase_order_id' => $otherPo->id])
            ->assertStatus(422)->assertJsonValidationErrors(['purchase_order_id']);
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 1000, 'method' => 'cash', 'purchase_order_id' => 999999])->assertStatus(422);
    }

    public function test_permissions_and_company_scope(): void
    {
        $warehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        Sanctum::actingAs($warehouse);
        $this->getJson('/api/v1/payables')->assertForbidden();
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertForbidden();
        $this->postJson($this->returnUrl(), ['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]], 'reason' => 'x'])->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->main]));
        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::OWNER, Company::factory()->create(), []));
        $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertNotFound();
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertNotFound();
        $this->assertSame(8, $this->stock());
        $this->assertDatabaseCount('supplier_payments', 0);
    }

    private function pay(int $amount, array $extra = []): int
    {
        return $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments", ['amount' => $amount, 'method' => 'cash', ...$extra])
            ->assertCreated()->json('data.id');
    }

    private function balance(): int
    {
        return $this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->assertOk()->json('data.balance');
    }

    public function test_a_payment_can_be_corrected_within_what_is_owed(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->pay(20000); // owed 56,000 → 36,000
        $url = "/api/v1/suppliers/{$this->supplier->id}/payments/{$id}";

        $this->patchJson($url, ['amount' => 26000, 'method' => 'bank_transfer', 'reference' => 'FT9', 'note' => 'fixed typo'])
            ->assertOk()->assertJsonPath('data.amount', 26000)->assertJsonPath('data.method', 'bank_transfer');
        $this->assertSame(30000, $this->balance());

        // Everything that is owed (56,000) may be paid in this one payment, not a đồng more.
        $this->patchJson($url, ['amount' => 56001])->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->patchJson($url, ['amount' => 56000])->assertOk();
        $this->assertSame(0, $this->balance());

        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.updated']);
        $log = AuditLog::where('event', 'supplier_payment.updated')->latest('id')->firstOrFail();
        $this->assertSame(26000, $log->old_values['amount']);
        $this->assertSame(56000, $log->new_values['amount']);
    }

    public function test_a_payment_can_be_voided_once_and_the_debt_comes_back(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->pay(30000);
        $this->assertSame(26000, $this->balance());
        $url = "/api/v1/suppliers/{$this->supplier->id}/payments/{$id}/void";

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson($url, ['reason' => 'Paid the wrong supplier'])
            ->assertOk()->assertJsonPath('data.voided', true)->assertJsonPath('data.void_reason', 'Paid the wrong supplier');

        $this->assertSame(56000, $this->balance()); // owed again
        $this->postJson($url, ['reason' => 'again'])->assertStatus(409);
        $this->patchJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$id}", ['amount' => 1000])->assertStatus(409);

        // It stays in the ledger, struck out, and is on the audit trail.
        $entry = collect($this->getJson("/api/v1/suppliers/{$this->supplier->id}/payables")->json('data.ledger'))
            ->firstWhere('id', $id);
        $this->assertTrue($entry['voided']);
        $this->assertSame('Paid the wrong supplier', $entry['void_reason']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.voided']);
        // A voided payment frees the order again: the whole amount may be paid.
        $this->pay(56000);
        $this->assertSame(0, $this->balance());
    }

    public function test_voiding_and_editing_need_the_pay_permission_and_the_right_supplier(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->pay(10000);
        $other = Supplier::factory()->for($this->company)->create();

        // The payment does not belong to this supplier.
        $this->patchJson("/api/v1/suppliers/{$other->id}/payments/{$id}", ['amount' => 5000])->assertNotFound();
        $this->postJson("/api/v1/suppliers/{$other->id}/payments/{$id}/void", ['reason' => 'x'])->assertNotFound();

        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]));
        $this->patchJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$id}", ['amount' => 5000])->assertForbidden();
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$id}/void", ['reason' => 'x'])->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::OWNER, Company::factory()->create(), []));
        $this->postJson("/api/v1/suppliers/{$this->supplier->id}/payments/{$id}/void", ['reason' => 'x'])->assertNotFound();
        $this->assertSame(0, \DB::table('supplier_payments')->whereNotNull('voided_at')->count());
    }
}
