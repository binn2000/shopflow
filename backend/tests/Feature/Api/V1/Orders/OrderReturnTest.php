<?php

namespace Tests\Feature\Api\V1\Orders;

use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType as T;
use App\Models\AuditLog;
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
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class OrderReturnTest extends TestCase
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
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'price' => 10000])->defaultVariant;
        $this->coke->update(['cost_price' => 6000]);
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 20)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main, $this->branch]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
    }

    /** @return array{0: int, 1: int} order id, order item id */
    private function sell(int $qty, ?array $orderDiscount = null, int $discount = 0): array
    {
        Sanctum::actingAs($this->cashier);
        $body = [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => $qty * 10000 - $discount,
            'payments' => [['method' => 'cash', 'amount' => $qty * 10000 - $discount, 'tendered' => 500000]],
        ];
        if ($orderDiscount !== null) {
            $body['order_discount'] = $orderDiscount;
        }
        $id = $this->postJson("/api/v1/stores/{$this->main->id}/orders", $body, ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()->json('data.id');

        return [$id, Order::find($id)->items()->first()->id];
    }

    private function stock(): int
    {
        return app(InventoryService::class)->quantity($this->main, $this->coke);
    }

    /** @param  array<string, mixed>  $extra */
    private function refund(int $orderId, int $itemId, int $qty, array $extra = [], array $headers = [])
    {
        return $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$orderId}/returns", [
            'lines' => [['order_item_id' => $itemId, 'quantity' => $qty]],
            'reason' => 'Customer changed mind',
            'refund_method' => 'cash',
            ...$extra,
        ], $headers);
    }

    public function test_partial_returns_refund_each_share_and_the_last_one_takes_the_remainder(): void
    {
        [$orderId, $itemId] = $this->sell(3, ['type' => 'amount', 'value' => 100], 100); // total 29,900
        $this->assertSame(17, $this->stock());

        Sanctum::actingAs($this->manager);
        $this->refund($orderId, $itemId, 1)->assertCreated()
            ->assertJsonPath('data.refund_amount', 9967) // 29,900 / 3 = 9,966.67 → half up
            ->assertJsonPath('data.refund_method', 'cash')
            ->assertJsonPath('data.items.0.quantity', 1);
        $this->assertSame(18, $this->stock());

        $this->refund($orderId, $itemId, 1)->assertCreated()->assertJsonPath('data.refund_amount', 9967);
        $this->refund($orderId, $itemId, 1)->assertCreated()->assertJsonPath('data.refund_amount', 9966); // exact remainder
        $this->assertSame(20, $this->stock());

        $this->assertSame(29900, (int) \DB::table('order_returns')->where('order_id', $orderId)->sum('refund_amount'));
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'sale_return', 'reference_type' => 'order_return', 'quantity_change' => 1]);

        // Nothing is left to return.
        $this->refund($orderId, $itemId, 1)->assertStatus(422)->assertJsonValidationErrors(['lines.0.quantity']);
        $this->assertSame(1, AuditLog::where('event', AuditEvent::OrderReturned->value)->where('summary', 'like', '%9966%')->count());
    }

    public function test_order_detail_and_list_show_what_was_returned(): void
    {
        [$orderId, $itemId] = $this->sell(4);
        Sanctum::actingAs($this->manager);
        $this->refund($orderId, $itemId, 3)->assertCreated();

        $this->getJson("/api/v1/stores/{$this->main->id}/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.returned_total', 30000)
            ->assertJsonPath('data.items.0.id', $itemId)
            ->assertJsonPath('data.items.0.returned_quantity', 3)
            ->assertJsonPath('data.returns.0.refund_amount', 30000)
            ->assertJsonPath('data.returns.0.created_by.id', $this->manager->id);

        $this->getJson("/api/v1/stores/{$this->main->id}/orders")->assertJsonPath('data.items.0.returned_total', 30000);
    }

    public function test_validation_and_state_rules(): void
    {
        [$orderId, $itemId] = $this->sell(2);
        [$otherOrder, $otherItem] = $this->sell(1);
        Sanctum::actingAs($this->manager);
        $url = "/api/v1/stores/{$this->main->id}/orders/{$orderId}/returns";

        $this->refund($orderId, $itemId, 3)->assertStatus(422)->assertJsonValidationErrors(['lines.0.quantity']);
        $this->refund($orderId, $otherItem, 1)->assertStatus(422)->assertJsonValidationErrors(['lines.0.order_item_id']); // another order's line
        $this->postJson($url, ['lines' => [['order_item_id' => $itemId, 'quantity' => 1], ['order_item_id' => $itemId, 'quantity' => 1]], 'reason' => 'x', 'refund_method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors(['lines.1.order_item_id']);
        $this->postJson($url, ['lines' => [], 'reason' => '', 'refund_method' => 'gold'])
            ->assertStatus(422)->assertJsonValidationErrors(['lines', 'reason', 'refund_method']);
        $this->assertSame(0, \DB::table('order_returns')->count());
        $this->assertSame(17, $this->stock()); // 20 − 2 − 1: nothing came back

        // A cancelled order cannot be returned.
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$otherOrder}/cancel", ['reason' => 'oops'])->assertOk();
        $this->refund($otherOrder, $otherItem, 1)->assertStatus(409);
    }

    public function test_returns_need_the_refund_permission_and_store_access(): void
    {
        [$orderId, $itemId] = $this->sell(2);

        Sanctum::actingAs($this->cashier);
        $this->refund($orderId, $itemId, 1)->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::MANAGER, $this->company, [$this->branch]));
        $this->refund($orderId, $itemId, 1)->assertForbidden(); // no access to the order's store

        Sanctum::actingAs($this->userWithRole(P::MANAGER, Company::factory()->create(), []));
        $this->refund($orderId, $itemId, 1)->assertNotFound(); // another company
        $this->assertSame(18, $this->stock());
    }

    public function test_written_off_goods_do_not_go_back_on_the_shelf(): void
    {
        [$orderId, $itemId] = $this->sell(2);
        Sanctum::actingAs($this->manager);

        $this->refund($orderId, $itemId, 1, ['restock' => false])->assertCreated()->assertJsonPath('data.restock', false);

        $this->assertSame(18, $this->stock());
        $this->assertDatabaseMissing('inventory_transactions', ['reference_type' => 'order_return']);
    }

    public function test_an_order_with_returns_cannot_be_cancelled_any_more(): void
    {
        [$orderId, $itemId] = $this->sell(2);
        Sanctum::actingAs($this->manager);
        $this->refund($orderId, $itemId, 1)->assertCreated();

        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$orderId}/cancel", ['reason' => 'all of it'])->assertStatus(409);
        $this->assertSame(19, $this->stock());
    }

    public function test_a_retried_request_with_the_same_key_refunds_once(): void
    {
        [$orderId, $itemId] = $this->sell(3);
        [$otherOrder, $otherItem] = $this->sell(1);
        Sanctum::actingAs($this->manager);
        $key = (string) Str::uuid();

        $first = $this->refund($orderId, $itemId, 1, [], ['Idempotency-Key' => $key])->assertCreated()->json('data.id');
        $this->refund($orderId, $itemId, 1, [], ['Idempotency-Key' => $key])
            ->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first);

        $this->assertSame(1, \DB::table('order_returns')->count());
        $this->assertSame(17, $this->stock()); // 20 − 3 − 1 + one unit that came back (not two)
        $this->refund($otherOrder, $otherItem, 1, [], ['Idempotency-Key' => $key])->assertStatus(409);
    }

    public function test_the_money_goes_back_the_way_it_came(): void
    {
        Sanctum::actingAs($this->cashier);
        // 5 × 10,000 = 50,000, paid 30,000 by card and 20,000 in cash.
        $orderId = $this->postJson("/api/v1/stores/{$this->main->id}/orders", [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => 5]],
            'expected_total' => 50000,
            'payments' => [['method' => 'card', 'amount' => 30000], ['method' => 'cash', 'amount' => 20000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $itemId = Order::find($orderId)->items()->first()->id;
        Sanctum::actingAs($this->manager);

        // Never paid by bank transfer.
        $this->refund($orderId, $itemId, 1, ['refund_method' => 'bank_transfer'])
            ->assertStatus(422)->assertJsonValidationErrors(['refund_method']);
        // 4 units = 40,000 cannot go back to a card that only took 30,000.
        $this->refund($orderId, $itemId, 4, ['refund_method' => 'card'])
            ->assertStatus(422)->assertJsonValidationErrors(['refund_method']);
        $this->assertSame(0, \DB::table('order_returns')->count());
        $this->assertSame(15, $this->stock()); // nothing was taken back

        // 3 units = 30,000 by card is exactly what the card paid; one more by card is refused, by cash it is fine.
        $this->refund($orderId, $itemId, 3, ['refund_method' => 'card'])->assertCreated();
        $this->refund($orderId, $itemId, 1, ['refund_method' => 'card'])->assertStatus(422);
        $this->refund($orderId, $itemId, 1, ['refund_method' => 'cash'])->assertCreated();
    }
}
