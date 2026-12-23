<?php

namespace Tests\Feature\Web;

use App\Actions\Cash\OpenCashShift;
use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\ConfirmOnlinePayment;
use App\Actions\Storefront\PlaceOnlineOrder;
use App\Cash\ShiftSummary;
use App\Enums\InventoryTransactionType as T;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Company;
use App\Models\OnlineOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockConflict;
use App\Models\StockHoldEvent;
use App\Models\Store;
use App\Models\User;
use App\Notifications\OnlineOrderOverdueNotification;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Storefront\Reservations;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

/** Rules for goods held for web orders (ADR-037). */
class StockHoldTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Store $store;

    private int $variant;

    private User $manager;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Mail::fake();
        config(['storefront.bank' => ['bin' => '970436', 'account' => '0123456789', 'name' => 'SHOP']]);
        $company = Company::factory()->create();
        $this->store = Store::factory()->for($company)->create();
        $this->variant = Product::factory()->for($company)->create(['price' => 10000, 'vat_rate' => 10])->defaultVariant->id;
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->variant, 5)]);
        $this->manager = $this->userWithRole(P::MANAGER, $company, [$this->store]);
        $this->cashier = $this->userWithRole(P::CASHIER, $company, [$this->store]);
    }

    private function webOrder(int $quantity = 4, PaymentMethod $method = PaymentMethod::Cash): OnlineOrder
    {
        return app(PlaceOnlineOrder::class)->execute($this->store, [
            'uuid' => (string) Str::uuid(), 'name' => 'Lan', 'phone' => '09'.random_int(10000000, 99999999), 'payment_method' => $method->value,
        ], [$this->variant => $quantity]);
    }

    private function paidOrder(int $quantity = 4): OnlineOrder
    {
        return app(ConfirmOnlinePayment::class)->execute($this->webOrder($quantity, PaymentMethod::BankTransfer), $this->cashier);
    }

    private function free(): int
    {
        return app(InventoryService::class)->quantity($this->store, Product::query()->firstOrFail()->defaultVariant)
            - (app(Reservations::class)->held($this->store->id, [$this->variant])[$this->variant] ?? 0);
    }

    private function tillSale(int $quantity, bool $offline = false)
    {
        $line = ['product_variant_id' => $this->variant, 'quantity' => $quantity];
        $body = ['lines' => [$line], 'expected_total' => 10000 * $quantity, 'payments' => [['method' => 'cash', 'amount' => 10000 * $quantity]]];
        if ($offline) {
            $body['lines'] = [$line + ['unit_price' => 10000, 'vat_rate' => 10]];
            $body += ['offline' => true, 'sold_at' => now()->toIso8601String(), 'sent_at' => now()->toIso8601String()];
        }

        return $this->actingAs($this->cashier, 'sanctum')
            ->postJson("/api/v1/stores/{$this->store->id}/orders", $body, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** @return list<string> */
    private function journal(OnlineOrder $order): array
    {
        return $order->holdEvents()->get()->map(fn (StockHoldEvent $e) => "{$e->type}:{$e->reason}:{$e->quantity}")->all();
    }

    public function test_the_online_till_cannot_sell_held_goods(): void
    {
        $this->webOrder(4);

        $this->tillSale(2)->assertStatus(409)
            ->assertJsonPath('errors.stock.0.available', 1)
            ->assertJsonPath('errors.stock.0.held', 4);
        $this->tillSale(1)->assertCreated();
    }

    public function test_a_paid_order_is_never_cancelled_by_time_and_managers_hear_once_that_it_is_overdue(): void
    {
        Notification::fake();
        $order = $this->paidOrder();
        $this->travel(48)->hours();

        $this->artisan('online-orders:expire')->assertSuccessful();
        $this->artisan('online-orders:expire')->assertSuccessful();

        $order->refresh();
        $this->assertSame(OnlineOrderStatus::Pending, $order->status);
        $this->assertTrue($order->isOverdue());
        $this->assertSame(1, $this->free());
        Notification::assertSentToTimes($this->manager, OnlineOrderOverdueNotification::class, 1);
        $this->assertSame([$order->id], OnlineOrder::query()->overdue()->pluck('id')->all());
    }

    public function test_cancelling_a_paid_order_leaves_a_refund_to_record_once_cash_from_the_drawer(): void
    {
        $shift = app(OpenCashShift::class)->execute($this->store, $this->manager, 100000, null);
        $order = $this->paidOrder();
        app(CancelOnlineOrder::class)->execute($order, $this->manager, 'Out of delivery area');
        $base = "/api/v1/stores/{$this->store->id}/online-orders";

        $this->actingAs($this->manager, 'sanctum')->getJson("{$base}?queue=refund_due")->assertOk()->assertJsonPath('data.items.0.refund_due', true);
        $this->actingAs($this->cashier, 'sanctum')->postJson("{$base}/{$order->id}/refund", ['method' => 'cash', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->manager, 'sanctum')->postJson("{$base}/{$order->id}/refund", ['method' => 'cash', 'note' => 'Paid at counter'])
            ->assertOk()->assertJsonPath('data.refund_due', false)->assertJsonPath('data.refund_method', 'cash');
        $this->actingAs($this->manager, 'sanctum')->postJson("{$base}/{$order->id}/refund", ['method' => 'cash', 'note' => 'again'])->assertStatus(409);

        $this->assertSame(60000, app(ShiftSummary::class)->for($shift->refresh())['expected_cash']);
    }

    public function test_money_arriving_after_expiry_becomes_a_refund(): void
    {
        $order = $this->webOrder(4, PaymentMethod::BankTransfer);
        $this->travel(25)->hours();
        $this->artisan('online-orders:expire');

        app(ConfirmOnlinePayment::class)->execute($order->refresh(), $this->cashier);

        $this->assertTrue($order->refresh()->refundDue());
        $this->assertSame(5, $this->free());
    }

    public function test_cancelling_gives_the_goods_back_exactly_once(): void
    {
        $order = $this->webOrder(4);
        $this->assertSame(1, $this->free());

        app(CancelOnlineOrder::class)->execute($order, $this->manager, 'Changed mind');
        $this->assertSame(5, $this->free());
        try {
            app(CancelOnlineOrder::class)->execute($order, $this->manager, 'Again');
            $this->fail('Cancelled twice.');
        } catch (ConflictHttpException) {
        }
        $this->artisan('online-orders:expire');

        $this->assertSame(5, $this->free());
        $this->assertSame(['held:placed:4', 'released:cancelled:4'], $this->journal($order));

        // The database itself refuses a second release or sale of the same line.
        $this->expectException(UniqueConstraintViolationException::class);
        (new StockHoldEvent)->forceFill($order->holdEvents()->get()->last()->only(['company_id', 'store_id', 'online_order_id', 'product_variant_id', 'quantity']) + [
            'type' => 'sold', 'closing' => true, 'reason' => 'completed', 'effective_at' => now(),
        ])->save();
    }

    public function test_the_journal_records_holding_expiry_and_sale(): void
    {
        $expired = $this->webOrder(1);
        $this->travel(25)->hours();
        $this->artisan('online-orders:expire');
        $sold = $this->webOrder(2);
        $this->actingAs($this->cashier, 'sanctum')->postJson("/api/v1/stores/{$this->store->id}/online-orders/{$sold->id}/complete")->assertOk();

        $this->assertSame(['held:placed:1', 'released:expired:1'], $this->journal($expired));
        $this->assertSame(['held:placed:2', 'sold:completed:2'], $this->journal($sold));
        $release = $expired->holdEvents()->get()->last();
        $this->assertTrue($release->effective_at->equalTo($expired->expires_at));
        $this->assertSame(Order::query()->sole()->id, $sold->holdEvents()->get()->last()->order_id);
        $this->actingAs($this->cashier, 'sanctum')->getJson("/api/v1/stores/{$this->store->id}/online-orders/{$sold->id}")
            ->assertJsonPath('data.hold_events.1.type', 'sold');
    }

    public function test_an_offline_sale_into_held_goods_opens_a_conflict_that_needs_stock_to_close(): void
    {
        $web = $this->webOrder(4);

        $this->tillSale(3, offline: true)->assertCreated()
            ->assertJsonPath('data.needs_review', true)
            ->assertJsonPath('data.review_flags', ['held_stock_taken']);

        $conflict = StockConflict::query()->sole();
        $this->assertSame(['offline_took_held', 2], [$conflict->type, $conflict->shortage]);
        $url = "/api/v1/stores/{$this->store->id}/stock-conflicts";
        $this->actingAs($this->cashier, 'sanctum')->getJson($url)->assertForbidden();
        $this->actingAs($this->manager, 'sanctum')->getJson("{$url}?resolved=0")->assertOk()->assertJsonPath('data.items.0.shortage_now', 2);
        $this->actingAs($this->manager, 'sanctum')->postJson("{$url}/{$conflict->id}/resolve", ['note' => 'ok'])->assertStatus(409);

        app(CancelOnlineOrder::class)->execute($web, $this->manager, 'Sold at the till');
        $this->actingAs($this->manager, 'sanctum')->postJson("{$url}/{$conflict->id}/resolve", ['note' => 'Cancelled the web order'])
            ->assertOk()->assertJsonPath('data.shortage_now', 0);
        $this->actingAs($this->manager, 'sanctum')->postJson("{$url}/{$conflict->id}/resolve", ['note' => 'again'])->assertStatus(409);
    }

    public function test_an_offline_oversell_is_a_conflict_too_and_an_ordinary_offline_sale_is_not(): void
    {
        $this->tillSale(2, offline: true)->assertCreated();
        $this->assertSame(0, StockConflict::query()->count());

        $this->tillSale(5, offline: true)->assertCreated();

        $this->assertSame(['offline_oversold', 2], StockConflict::query()->get(['type', 'shortage'])->map(fn ($c) => [$c->type, $c->shortage])->sole());
    }
}
