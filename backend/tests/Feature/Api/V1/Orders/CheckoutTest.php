<?php

namespace Tests\Feature\Api\V1\Orders;

use App\Enums\InventoryTransactionType as T;
use App\Events\OrderCompleted;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use App\Support\DiscountApproval;
use App\Support\SaleFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke; // 10,000 VAT 10, stock 20

    private ProductVariant $milk; // 25,000 VAT 5, stock 5

    private ProductVariant $bag;  // 2,000, stock not tracked

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE', 'price' => 10000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['name' => 'Milk', 'sku' => 'MILK', 'price' => 25000, 'vat_rate' => 5])->defaultVariant;
        $this->bag = Product::factory()->for($this->company)->create(['name' => 'Bag', 'sku' => 'BAG', 'price' => 2000, 'track_inventory' => false])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 20), new StockLine($this->milk->id, 5)]);

        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        Sanctum::actingAs($this->cashier);
    }

    /** coke × 3 + milk × 2 = 80,000, paid with 100,000 cash. */
    private function body(array $overrides = []): array
    {
        return array_merge([
            'lines' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 3],
                ['product_variant_id' => $this->milk->id, 'quantity' => 2],
            ],
            'expected_total' => 80000,
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ], $overrides);
    }

    private function checkout(array $body, ?string $key = null, ?Store $store = null): TestResponse
    {
        return $this->postJson(
            '/api/v1/stores/'.($store ?? $this->main)->id.'/orders',
            $body,
            ['Idempotency-Key' => $key ?? (string) Str::uuid()],
        );
    }

    private function qty(ProductVariant $v, ?Store $s = null): int
    {
        return app(InventoryService::class)->quantity($s ?? $this->main, $v);
    }

    private function approvalFor(array $body, string $key, ?Store $store = null, ?User $cashier = null): string
    {
        return DiscountApproval::issue(
            $this->manager,
            $this->company->id,
            ($cashier ?? $this->cashier)->id,
            ($store ?? $this->main)->id,
            $key,
            SaleFingerprint::cart($body['lines'], $body['order_discount'] ?? null),
        )['token'];
    }

    public function test_checkout_creates_order_items_payment_and_takes_stock_in_one_go(): void
    {
        Event::fake([OrderCompleted::class]);
        $customer = Customer::factory()->for($this->company)->create();

        $res = $this->checkout($this->body(['customer_id' => $customer->id, 'note' => 'Bag requested']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.store.id', $this->main->id)
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.cashier.id', $this->cashier->id)
            ->assertJsonPath('data.gross_total', 80000)
            ->assertJsonPath('data.total', 80000)
            ->assertJsonPath('data.paid_total', 80000)
            ->assertJsonPath('data.change_due', 20000)
            // VAT is included: 30,000 × 10/110 → 2,727; 50,000 × 5/105 → 2,381
            ->assertJsonPath('data.vat_by_rate.5', 2381)
            ->assertJsonPath('data.vat_by_rate.10', 2727)
            ->assertJsonPath('data.vat_total', 5108)
            ->assertJsonPath('data.items.0.sku', 'COKE')
            ->assertJsonPath('data.items.0.product_name', 'Coke')
            ->assertJsonPath('data.items.0.unit_price', 10000)
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonPath('data.items.0.total', 30000)
            ->assertJsonPath('data.items.1.vat_rate', 5)
            ->assertJsonPath('data.payments.0.method', 'cash')
            ->assertJsonPath('data.payments.0.amount', 80000)
            ->assertJsonPath('data.payments.0.tendered', 100000)
            ->assertJsonPath('data.payments.0.change', 20000)
            ->assertJsonPath('data.payments.0.status', 'paid')
            ->assertJsonMissingPath('data.items.0.cost_price'); // cost is not shown at the till

        $this->assertMatchesRegularExpression('/^ORD-\d{6}$/', $res->json('data.code'));
        $order = Order::findOrFail($res->json('data.id'));
        $this->assertSame(17, $this->qty($this->coke));
        $this->assertSame(3, $this->qty($this->milk));
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'sku' => 'COKE', 'cost_price' => 7000]);
        $this->assertDatabaseHas('inventory_transactions', [
            'store_id' => $this->main->id, 'product_variant_id' => $this->coke->id, 'type' => 'sale',
            'quantity_change' => -3, 'reference_type' => 'order', 'reference_id' => $order->id, 'user_id' => $this->cashier->id,
        ]);
        Event::assertDispatched(OrderCompleted::class, fn (OrderCompleted $e) => $e->order->is($order));
    }

    public function test_prices_come_from_the_server_and_a_different_client_total_is_refused(): void
    {
        $this->checkout($this->body(['expected_total' => 79000, 'lines' => [
            ['product_variant_id' => $this->coke->id, 'quantity' => 3, 'unit_price' => 1], // ignored
            ['product_variant_id' => $this->milk->id, 'quantity' => 2],
        ]]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.pricing.expected_total', 79000)
            ->assertJsonPath('errors.pricing.total', 80000);

        $this->assertSame(0, Order::count());
        $this->assertSame(20, $this->qty($this->coke));
    }

    public function test_shortage_rolls_back_everything(): void
    {
        $this->checkout($this->body([
            'lines' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 3],
                ['product_variant_id' => $this->milk->id, 'quantity' => 6], // only 5
            ],
            'expected_total' => 180000,
            'payments' => [['method' => 'card', 'amount' => 180000]],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('errors.stock.0.sku', 'MILK')
            ->assertJsonPath('errors.stock.0.available', 5);

        $this->assertSame(0, Order::count());
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(20, $this->qty($this->coke));
        $this->assertDatabaseMissing('inventory_transactions', ['type' => 'sale']);
    }

    public function test_untracked_items_sell_without_stock(): void
    {
        $this->checkout($this->body([
            'lines' => [['product_variant_id' => $this->bag->id, 'quantity' => 2]],
            'expected_total' => 4000,
            'payments' => [['method' => 'cash', 'amount' => 4000]],
        ]))->assertCreated()->assertJsonPath('data.change_due', 0);

        $this->assertDatabaseMissing('inventory_transactions', ['product_variant_id' => $this->bag->id]);
    }

    public function test_retry_with_the_same_key_returns_the_same_order_without_charging_twice(): void
    {
        $key = (string) Str::uuid();
        $first = $this->checkout($this->body(), $key)->assertCreated();

        $this->checkout($this->body(), strtoupper($key))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame(1, Order::count());
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(17, $this->qty($this->coke));
    }

    public function test_a_failed_attempt_can_be_retried_with_the_same_key(): void
    {
        $key = (string) Str::uuid();
        $this->checkout($this->body(['expected_total' => 1]), $key)->assertStatus(409);
        $this->checkout($this->body(), $key)->assertCreated();
    }

    public function test_reusing_a_key_for_another_sale_or_by_another_cashier_is_refused(): void
    {
        $key = (string) Str::uuid();
        $this->checkout($this->body(), $key)->assertCreated();

        $this->checkout($this->body(['note' => 'changed']), $key)->assertStatus(409);

        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->main]));
        $this->checkout($this->body(), $key)->assertStatus(409);

        $this->assertSame(1, Order::count());
    }

    public function test_idempotency_key_header_is_required(): void
    {
        $this->postJson("/api/v1/stores/{$this->main->id}/orders", $this->body())
            ->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
        $this->checkout($this->body(), 'not-a-uuid')->assertJsonValidationErrors(['idempotency_key']);
    }

    public function test_discount_within_cashier_limit_needs_no_approval(): void
    {
        // 10% off coke line (3,000) — exactly at the limit.
        $res = $this->checkout($this->body([
            'lines' => [
                ['product_variant_id' => $this->coke->id, 'quantity' => 3, 'discount' => ['type' => 'percent', 'value' => 10]],
                ['product_variant_id' => $this->milk->id, 'quantity' => 2],
            ],
            'expected_total' => 77000,
        ]))->assertCreated()
            ->assertJsonPath('data.line_discount_total', 3000)
            ->assertJsonPath('data.items.0.discount_input.type', 'percent')
            ->assertJsonPath('data.items.0.line_discount', 3000);

        $this->assertNull(Order::find($res->json('data.id'))->discount_approved_by);
    }

    public function test_discount_above_the_limit_needs_an_approval_for_this_exact_sale(): void
    {
        $key = (string) Str::uuid();
        $body = $this->body([
            'order_discount' => ['type' => 'percent', 'value' => 20],
            'expected_total' => 64000,
        ]);

        $this->checkout($body, $key)
            ->assertUnprocessable()->assertJsonValidationErrors(['discount_approval_token']);

        // Token for another sale key / another store / a different cart → refused.
        $this->checkout($body + ['discount_approval_token' => $this->approvalFor($body, (string) Str::uuid())], $key)
            ->assertJsonValidationErrors(['discount_approval_token']);
        $this->checkout($body + ['discount_approval_token' => $this->approvalFor($body, $key, $this->branch)], $key)
            ->assertJsonValidationErrors(['discount_approval_token']);
        $smaller = $this->body(['order_discount' => ['type' => 'percent', 'value' => 15]]);
        $this->checkout($body + ['discount_approval_token' => $this->approvalFor($smaller, $key)], $key)
            ->assertJsonValidationErrors(['discount_approval_token']);

        $res = $this->checkout($body + ['discount_approval_token' => $this->approvalFor($body, $key)], $key)
            ->assertCreated()
            ->assertJsonPath('data.order_discount', 16000)
            ->assertJsonPath('data.total', 64000)
            ->assertJsonPath('data.discount_approved_by.id', $this->manager->id);

        $this->assertNotNull(Order::find($res->json('data.id'))->discount_approval_nonce);
    }

    public function test_an_approval_token_is_single_use(): void
    {
        $key = (string) Str::uuid();
        $body = $this->body(['order_discount' => ['type' => 'percent', 'value' => 20], 'expected_total' => 64000]);
        $token = $this->approvalFor($body, $key);

        // A retry with the same key is a replay, so to reach the nonce check the first order must no
        // longer own the key: the token's nonce then stays on "another" order.
        $this->checkout($body + ['discount_approval_token' => $token], $key)->assertCreated();
        Order::query()->update(['idempotency_key' => (string) Str::uuid()]);

        $this->checkout($body + ['discount_approval_token' => $token], $key)
            ->assertUnprocessable()
            ->assertJsonPath('errors.discount_approval_token.0', 'This approval was already used for another sale.');
        $this->assertSame(1, Order::count());
    }

    public function test_a_failed_checkout_does_not_consume_the_approval(): void
    {
        $key = (string) Str::uuid();
        $body = $this->body([
            'lines' => [['product_variant_id' => $this->milk->id, 'quantity' => 6]], // only 5 in stock
            'order_discount' => ['type' => 'percent', 'value' => 50],
            'expected_total' => 75000,
            'payments' => [['method' => 'cash', 'amount' => 75000]],
        ]);
        $token = $this->approvalFor($body, $key);
        $this->checkout($body + ['discount_approval_token' => $token], $key)->assertStatus(409);

        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->milk->id, 1)]);
        $this->checkout($body + ['discount_approval_token' => $token], $key)->assertCreated();
    }

    public function test_manager_may_give_large_discounts_without_a_token(): void
    {
        Sanctum::actingAs($this->manager);

        $res = $this->checkout($this->body([
            'order_discount' => ['type' => 'amount', 'value' => 80000],
            'expected_total' => 0,
            'payments' => [],
        ]))->assertCreated()->assertJsonPath('data.total', 0)->assertJsonPath('data.payments', []);

        $this->assertSame($this->manager->id, Order::find($res->json('data.id'))->discount_approved_by);
    }

    public function test_split_payment_with_cash_change(): void
    {
        $this->checkout($this->body(['payments' => [
            ['method' => 'card', 'amount' => 50000, 'reference' => 'VISA-1234'],
            ['method' => 'cash', 'amount' => 50000],
        ]]))->assertCreated()
            ->assertJsonPath('data.change_due', 20000)
            ->assertJsonPath('data.payments.0.method', 'card')
            ->assertJsonPath('data.payments.0.amount', 50000)
            ->assertJsonPath('data.payments.0.reference', 'VISA-1234')
            ->assertJsonPath('data.payments.1.amount', 30000)
            ->assertJsonPath('data.payments.1.tendered', 50000)
            ->assertJsonPath('data.payments.1.change', 20000);
    }

    public function test_payment_rules(): void
    {
        foreach ([
            [[['method' => 'card', 'amount' => 90000]], 'Card and bank transfer payments cannot exceed the total.'],
            [[['method' => 'bank_transfer', 'amount' => 30000], ['method' => 'card', 'amount' => 30000]], 'Payments do not cover the total.'],
            [[['method' => 'cash', 'amount' => 50000], ['method' => 'cash', 'amount' => 50000]], 'Use a single cash payment.'],
            [[['method' => 'card', 'amount' => 80000], ['method' => 'cash', 'amount' => 1000]], 'No cash is due: remove the cash payment.'],
            [[], 'Add a payment.'],
        ] as [$payments, $message]) {
            $this->checkout($this->body(['payments' => $payments]))
                ->assertUnprocessable()
                ->assertJsonPath('errors.payments.0', $message);
        }

        $this->checkout($this->body(['payments' => [['method' => 'crypto', 'amount' => 80000]]]))
            ->assertJsonValidationErrors(['payments.0.method']);
        $this->assertSame(0, Order::count());
    }

    public function test_sale_validation(): void
    {
        $foreign = Product::factory()->create(['price' => 1000])->defaultVariant;
        $inactive = Product::factory()->for($this->company)->create(['is_active' => false])->defaultVariant;
        $otherCustomer = Customer::factory()->create();

        $this->checkout($this->body(['lines' => [
            ['product_variant_id' => $foreign->id, 'quantity' => 1],
            ['product_variant_id' => $inactive->id, 'quantity' => 1],
        ]]))->assertJsonValidationErrors(['lines.0.product_variant_id', 'lines.1.product_variant_id']);

        $this->checkout($this->body(['customer_id' => $otherCustomer->id]))->assertJsonValidationErrors(['customer_id']);

        $this->checkout($this->body(['lines' => [
            ['product_variant_id' => $this->coke->id, 'quantity' => 1, 'discount' => ['type' => 'percent', 'value' => 101]],
            ['product_variant_id' => $this->coke->id, 'quantity' => 0],
        ]]))->assertJsonValidationErrors(['lines.0.discount.value', 'lines.1.product_variant_id', 'lines.1.quantity']);

        $this->checkout(['lines' => []])->assertJsonValidationErrors(['lines', 'expected_total', 'payments']);
        $this->assertSame(0, Order::count());
    }

    public function test_authorization_and_store_scope(): void
    {
        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]));
        $this->checkout($this->body())->assertForbidden();

        Sanctum::actingAs($this->cashier);
        $this->checkout($this->body(), null, $this->branch)->assertForbidden(); // not assigned

        $otherStore = Store::factory()->create();
        $this->checkout($this->body(), null, $otherStore)->assertNotFound();

        $this->main->update(['is_active' => false]);
        $this->checkout($this->body())->assertJsonValidationErrors(['store']);

        $this->assertSame(0, Order::count());
    }
}
