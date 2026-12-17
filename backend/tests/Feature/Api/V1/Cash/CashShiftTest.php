<?php

namespace Tests\Feature\Api\V1\Cash;

use App\Actions\Orders\CreateOrderReturn;
use App\Enums\InventoryTransactionType as T;
use App\Enums\PaymentMethod;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CashShiftTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-14 08:00:00');
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['price' => 12000])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 50)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main, $this->branch]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(string $suffix = '', ?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->main)->id.'/cash-shifts'.$suffix;
    }

    private function open(int $float = 500000, ?Store $store = null)
    {
        return $this->postJson($this->url('', $store), ['opening_float' => $float]);
    }

    /** @param  list<array{method: string, amount: int}>  $payments */
    private function sell(int $qty, array $payments): Order
    {
        Carbon::setTestNow(now()->addSecond());
        $id = $this->postJson("/api/v1/stores/{$this->main->id}/orders", [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => 12000 * $qty,
            'payments' => $payments,
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

        return Order::findOrFail($id);
    }

    public function test_one_open_drawer_per_store(): void
    {
        Sanctum::actingAs($this->cashier);
        $this->open()->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.opening_float', 500000)
            ->assertJsonPath('data.summary.expected_cash', 500000);

        $this->open()->assertStatus(409);
        Sanctum::actingAs($this->manager);
        $this->open(100000)->assertStatus(409); // anyone, same store
        $this->open(100000, $this->branch)->assertCreated(); // another store is independent
        $this->assertDatabaseHas('audit_logs', ['event' => 'cash_shift.opened']);
    }

    public function test_the_expected_cash_follows_sales_cancellations_returns_and_movements(): void
    {
        Sanctum::actingAs($this->cashier);
        $shiftId = $this->open(500000)->json('data.id');

        // 2 cokes = 24,000: cash 50,000 handed over, 26,000 change → 24,000 stays in the drawer.
        $cashSale = $this->sell(2, [['method' => 'cash', 'amount' => 50000]]);
        $this->sell(1, [['method' => 'card', 'amount' => 12000]]); // never enters the drawer
        $this->sell(3, [['method' => 'cash', 'amount' => 36000]]); // 36,000
        $current = $this->getJson($this->url('/current'))->assertOk()->json('data.summary');
        $this->assertSame(60000, $current['cash_sales']);
        $this->assertSame(12000, $current['card_sales']);
        $this->assertSame(3, $current['orders_count']);
        $this->assertSame(560000, $current['expected_cash']);

        // The first sale is cancelled by the manager: its cash goes back to the customer.
        Sanctum::actingAs($this->manager);
        Carbon::setTestNow(now()->addSecond());
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$cashSale->id}/cancel", ['reason' => 'Changed mind'])->assertOk();
        // One coke of the 36,000 sale comes back, refunded in cash.
        $line = Order::query()->where('total', 36000)->firstOrFail()->items()->firstOrFail();
        Carbon::setTestNow(now()->addSecond());
        app(CreateOrderReturn::class)->execute(Order::query()->where('total', 36000)->firstOrFail(), $this->manager, [['order_item_id' => $line->id, 'quantity' => 1]], 'Wrong flavour', PaymentMethod::Cash);

        Sanctum::actingAs($this->cashier);
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_in', 'amount' => 50000, 'reason' => 'Extra change from the safe'])->assertCreated();
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_out', 'amount' => 100000, 'reason' => 'Bank deposit'])->assertCreated();

        // 500,000 + 60,000 − 24,000 (cancelled) − 12,000 (returned) + 50,000 − 100,000
        $summary = $this->getJson($this->url('/current'))->json('data.summary');
        $this->assertSame(24000, $summary['cash_cancellations']);
        $this->assertSame(12000, $summary['cash_returns']);
        $this->assertSame(50000, $summary['pay_in']);
        $this->assertSame(100000, $summary['pay_out']);
        $this->assertSame(474000, $summary['expected_cash']);
        $this->assertCount(2, $this->getJson($this->url('/current'))->json('data.movements'));
    }

    public function test_a_pay_out_cannot_exceed_what_the_drawer_holds(): void
    {
        Sanctum::actingAs($this->cashier);
        $shiftId = $this->open(100000)->json('data.id');

        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_out', 'amount' => 100001, 'reason' => 'Too much'])
            ->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_out', 'amount' => 100000, 'reason' => 'All of it'])->assertCreated();
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_out', 'amount' => 1, 'reason' => 'Nothing left'])->assertStatus(422);
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_in', 'amount' => 0, 'reason' => 'x'])->assertStatus(422);
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'steal', 'amount' => 5, 'reason' => 'x'])->assertStatus(422);
    }

    public function test_closing_stores_the_expected_cash_and_the_difference(): void
    {
        Sanctum::actingAs($this->cashier);
        $shiftId = $this->open(500000)->json('data.id');
        $this->sell(2, [['method' => 'cash', 'amount' => 24000]]); // expected 524,000
        Carbon::setTestNow(now()->addMinute());

        // A difference needs a reason.
        $this->postJson($this->url("/{$shiftId}/close"), ['counted_cash' => 520000])->assertStatus(422)->assertJsonValidationErrors(['note']);
        $this->postJson($this->url("/{$shiftId}/close"), ['counted_cash' => 520000, 'note' => 'Gave 4,000 change from my pocket'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.counted_cash', 520000)
            ->assertJsonPath('data.expected_cash', 524000)
            ->assertJsonPath('data.difference', -4000)
            ->assertJsonPath('data.closed_by.id', $this->cashier->id);

        $this->assertDatabaseHas('audit_logs', ['event' => 'cash_shift.closed']);
        $this->getJson($this->url('/current'))->assertOk()->assertJsonPath('data', []); // nothing open
        $this->postJson($this->url("/{$shiftId}/close"), ['counted_cash' => 1])->assertStatus(409);
        $this->postJson($this->url("/{$shiftId}/movements"), ['type' => 'pay_in', 'amount' => 1000, 'reason' => 'late'])->assertStatus(409);

        // The closed shift stays as it was even though more cash comes in afterwards.
        $this->open(0)->assertCreated();
        $this->sell(1, [['method' => 'cash', 'amount' => 12000]]);
        Sanctum::actingAs($this->manager);
        $this->getJson($this->url("/{$shiftId}"))->assertOk()->assertJsonPath('data.summary.expected_cash', 524000);
    }

    public function test_an_exact_count_needs_no_note(): void
    {
        Sanctum::actingAs($this->cashier);
        $shiftId = $this->open(100000)->json('data.id');
        $this->postJson($this->url("/{$shiftId}/close"), ['counted_cash' => 100000])
            ->assertOk()->assertJsonPath('data.difference', 0);
    }

    public function test_permissions_and_store_scope(): void
    {
        $warehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        Sanctum::actingAs($warehouse);
        $this->open()->assertForbidden();
        $this->getJson($this->url('/current'))->assertForbidden();

        Sanctum::actingAs($this->cashier);
        $shiftId = $this->open()->json('data.id');
        $this->getJson($this->url('/current'))->assertOk(); // the person at the till may look
        $this->getJson($this->url())->assertForbidden(); // but history needs cash.view
        $this->getJson($this->url("/{$shiftId}"))->assertForbidden();
        $this->open(1, $this->branch)->assertForbidden(); // not assigned to Branch

        Sanctum::actingAs($this->manager);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->getJson($this->url('?status=closed'))->assertJsonPath('data.meta.total', 0);
        $this->getJson($this->url("/{$shiftId}", $this->branch))->assertNotFound(); // wrong store

        Sanctum::actingAs($this->userWithRole(P::OWNER, Company::factory()->create(), []));
        $this->getJson($this->url("/{$shiftId}"))->assertNotFound(); // another company's store does not exist for them
    }

    public function test_a_store_can_require_an_open_drawer_for_cash_sales(): void
    {
        config(['pos.require_open_shift' => true]);
        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/v1/pos/config')->assertOk()->assertJsonPath('data.shift_required', true);

        $cashBody = [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]],
            'expected_total' => 12000,
            'payments' => [['method' => 'cash', 'amount' => 12000]],
        ];
        $sale = fn (array $body) => $this->postJson("/api/v1/stores/{$this->main->id}/orders", $body, ['Idempotency-Key' => (string) Str::uuid()]);

        $sale($cashBody)->assertStatus(409)->assertJsonPath('message', 'Open the cash drawer before taking cash.');
        $sale([...$cashBody, 'payments' => [['method' => 'card', 'amount' => 12000]]])->assertCreated(); // no cash, no drawer needed

        $this->open()->assertCreated();
        $sale($cashBody)->assertCreated();
        $this->assertSame(1, Order::where('total', 12000)->whereHas('payments', fn ($q) => $q->where('method', 'cash'))->count());
    }

    public function test_the_drawer_is_optional_by_default(): void
    {
        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/v1/pos/config')->assertJsonPath('data.shift_required', false);
        $this->sell(1, [['method' => 'cash', 'amount' => 12000]]); // works with no shift open
    }
}
