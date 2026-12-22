<?php

namespace Tests\Feature\Api\V1\Orders;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Notifications\OrderNeedsReviewNotification;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use App\Support\OfflineClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

/** ADR-035: offline sales are accepted when they sync — the till's prices and clock are kept, stock may go negative. */
class OfflineSaleTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Store $store;

    private ProductVariant $coke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $company = Company::factory()->create();
        $this->store = Store::factory()->for($company)->create();
        $this->coke = Product::factory()->for($company)->create(['name' => 'Coke', 'price' => 10000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->coke->id, 2)]);
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $company, [$this->store]));
        $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00:00'));
    }

    /** @param array<string, mixed> $over */
    private function sale(array $over = [], int $price = 10000, int $qty = 1): array
    {
        return array_merge([
            'offline' => true,
            'sold_at' => CarbonImmutable::now()->subMinutes(2)->toIso8601String(),
            // The till's clock at sync time: correct, unless a test says otherwise.
            'sent_at' => CarbonImmutable::now()->toIso8601String(),
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty, 'unit_price' => $price, 'vat_rate' => 10]],
            'expected_total' => $price * $qty,
            'payments' => [['method' => 'cash', 'amount' => $price * $qty]],
        ], $over);
    }

    private function postSale(array $body, ?string $key = null)
    {
        return $this->postJson("/api/v1/stores/{$this->store->id}/orders", $body, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    public function test_an_offline_sale_keeps_the_till_time_and_is_marked(): void
    {
        $r = $this->postSale($this->sale(['sent_at' => CarbonImmutable::now()->subMinutes(2)->toIso8601String()]))->assertCreated()
            ->assertJsonPath('data.is_offline', true)
            ->assertJsonPath('data.needs_review', false)
            ->assertJsonPath('data.clock_skew_seconds', 120);

        $order = Order::findOrFail($r->json('data.id'));
        $this->assertSame('2026-12-21 09:58:00', $order->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 10:00:00', $order->synced_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, Inventory::where('product_variant_id', $this->coke->id)->value('quantity'));
    }

    public function test_the_price_the_customer_saw_is_kept_even_if_the_price_changed(): void
    {
        $this->coke->forceFill(['price' => 12000])->save();

        $r = $this->postSale($this->sale(price: 10000))->assertCreated()->assertJsonPath('data.total', 10000)
            ->assertJsonPath('data.review_flags', ['price_changed'])
            ->assertJsonPath('data.needs_review', false);
        $this->assertSame(10000, Order::findOrFail($r->json('data.id'))->items()->value('unit_price'));
    }

    public function test_stock_goes_negative_instead_of_refusing_the_sale_and_the_order_is_flagged(): void
    {
        $r = $this->postSale($this->sale(qty: 5))->assertCreated()
            ->assertJsonPath('data.needs_review', true)
            ->assertJsonPath('data.review_flags', ['negative_stock']);

        $this->assertSame(-3, Inventory::where('product_variant_id', $this->coke->id)->value('quantity'));
        $this->assertDatabaseHas('inventory_transactions', ['quantity_before' => 2, 'quantity_after' => -3, 'reference_id' => $r->json('data.id')]);
    }

    public function test_an_online_sale_still_cannot_oversell(): void
    {
        $body = $this->sale(['offline' => false], qty: 5);
        unset($body['sold_at'], $body['sent_at'], $body['lines'][0]['unit_price'], $body['lines'][0]['vat_rate']);

        $this->postSale($body)->assertStatus(409);
        $this->assertSame(2, Inventory::where('product_variant_id', $this->coke->id)->value('quantity'));
    }

    public function test_an_online_sale_ignores_prices_and_time_sent_by_the_till(): void
    {
        $this->postSale($this->sale(['offline' => false], price: 1), key: null)->assertStatus(409)->assertJsonPath('errors.pricing.total', 10000);
    }

    public function test_an_item_taken_off_sale_meanwhile_is_still_accepted_and_flagged(): void
    {
        $this->coke->product->forceFill(['is_active' => false])->save();

        $this->postSale($this->sale())->assertCreated()
            ->assertJsonPath('data.needs_review', true)
            ->assertJsonPath('data.review_flags', ['item_unavailable']);
    }

    public function test_a_sale_that_waited_long_with_a_correct_clock_is_not_flagged(): void
    {
        $late = $this->postSale($this->sale(['sold_at' => CarbonImmutable::now()->subHours(30)->toIso8601String()]))->assertCreated()
            ->assertJsonPath('data.needs_review', false)
            ->assertJsonPath('data.clock_skew_seconds', 0);
        $this->assertEmpty($late->json('data.review_flags'));
        $this->assertSame('2026-12-20 04:00:00', Order::findOrFail($late->json('data.id'))->created_at->format('Y-m-d H:i:s'));
    }

    public function test_a_wrong_till_clock_needs_review_and_a_future_time_is_not_booked_ahead(): void
    {
        $slow = CarbonImmutable::now()->subHours(30);
        $this->postSale($this->sale(['sold_at' => $slow->subMinute()->toIso8601String(), 'sent_at' => $slow->toIso8601String()]))->assertCreated()
            ->assertJsonPath('data.needs_review', true)
            ->assertJsonPath('data.review_flags', ['clock_skew_major']);

        $fast = CarbonImmutable::now()->addMinutes(20);
        $ahead = $this->postSale($this->sale(['sold_at' => $fast->toIso8601String(), 'sent_at' => $fast->toIso8601String()]))->assertCreated()
            ->assertJsonPath('data.review_flags', ['clock_ahead']);
        $this->assertSame('2026-12-21 10:00:00', Order::findOrFail($ahead->json('data.id'))->created_at->format('Y-m-d H:i:s'));
    }

    public function test_an_offline_sale_must_say_what_the_till_clock_reads_now(): void
    {
        $body = $this->sale();
        unset($body['sent_at']);
        $this->postSale($body)->assertStatus(422)->assertJsonValidationErrors('sent_at');
    }

    public function test_a_sale_older_than_the_limit_is_refused(): void
    {
        $this->postSale($this->sale(['sold_at' => CarbonImmutable::now()->subDays(8)->toIso8601String()]))
            ->assertStatus(422)->assertJsonValidationErrors('sold_at');
    }

    public function test_a_retried_offline_sale_returns_the_same_order(): void
    {
        $key = (string) Str::uuid();
        $body = $this->sale();
        $first = $this->postSale($body, $key)->assertCreated()->json('data.id');
        $this->travel(5)->minutes();
        $body['sent_at'] = CarbonImmutable::now()->toIso8601String();
        $this->postSale($body, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first);

        $this->assertSame(1, Order::count());
        $this->assertSame(1, Inventory::where('product_variant_id', $this->coke->id)->value('quantity'));
    }

    public function test_the_clock_tiers(): void
    {
        $now = CarbonImmutable::parse('2026-12-21 10:00:00');
        $flags = fn (int $behind) => OfflineClock::assess($now->subSeconds($behind), $now->subSeconds($behind), $now);

        $this->assertSame([], $flags(299)['flags']);
        $this->assertSame([], $flags(1800)['flags']);              // 5 min – 1 h: only the skew is stored
        $this->assertSame(['clock_skew_minor'], $flags(7200)['flags']);
        $this->assertFalse($flags(7200)['review']);
        $this->assertSame(['clock_skew_major'], $flags(90000)['flags']);
        $this->assertTrue($flags(90000)['review']);
    }

    public function test_a_flagged_sale_notifies_only_those_who_can_review(): void
    {
        Notification::fake();
        $company = $this->store->company;
        $manager = $this->userWithRole(P::MANAGER, $company, [$this->store]);
        $elsewhere = $this->userWithRole(P::MANAGER, $company, []);
        $cashier = $this->userWithRole(P::CASHIER, $company, [$this->store]);
        Sanctum::actingAs($cashier);

        $this->postSale($this->sale())->assertCreated();
        Notification::assertNothingSent();

        $this->postSale($this->sale(qty: 5))->assertCreated()->assertJsonPath('data.needs_review', true);
        Notification::assertSentTo($manager, OrderNeedsReviewNotification::class, fn ($n) => in_array('negative_stock', $n->flags, true));
        Notification::assertNotSentTo($elsewhere, OrderNeedsReviewNotification::class);
        Notification::assertNotSentTo($cashier, OrderNeedsReviewNotification::class);
    }

    public function test_a_manager_marks_a_flagged_sale_as_reviewed_once(): void
    {
        $company = $this->store->company;
        $id = $this->postSale($this->sale(qty: 5))->assertCreated()->json('data.id');
        $url = "/api/v1/stores/{$this->store->id}/orders/{$id}/review";

        $this->postJson($url)->assertForbidden();   // the cashier

        $manager = $this->userWithRole(P::MANAGER, $company, [$this->store]);
        Sanctum::actingAs($manager);
        $this->getJson("/api/v1/stores/{$this->store->id}/orders?needs_review=1")->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->postJson($url, ['note' => 'Counted the shelf'])->assertOk()
            ->assertJsonPath('data.needs_review', false)
            ->assertJsonPath('data.review_note', 'Counted the shelf')
            ->assertJsonPath('data.reviewed_by.id', $manager->id)
            ->assertJsonPath('data.review_flags', ['negative_stock']);
        $this->getJson("/api/v1/stores/{$this->store->id}/orders?needs_review=1")->assertJsonPath('data.meta.total', 0);
        $this->postJson($url)->assertStatus(409);
    }

    public function test_an_offline_sale_stands_when_its_customer_was_deactivated_meanwhile(): void
    {
        $customer = Customer::factory()->for($this->store->company)->create(['is_active' => false]);

        $this->postSale($this->sale(['customer_id' => $customer->id]))->assertCreated()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.review_flags', ['customer_unavailable'])
            ->assertJsonPath('data.needs_review', false);
    }

    public function test_pos_config_tells_the_till_its_offline_limits(): void
    {
        $this->getJson('/api/v1/pos/config')->assertOk()->assertJsonPath('data.offline_max_hours', 72)->assertJsonPath('data.offline_max_orders', 200);
    }

    public function test_the_catalog_for_the_till_lists_sellable_variants_without_cost(): void
    {
        Product::factory()->for($this->coke->company)->create(['name' => 'Hidden', 'is_active' => false]);

        $r = $this->getJson('/api/v1/pos/catalog?per_page=50')->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.sku', $this->coke->sku)
            ->assertJsonPath('data.items.0.product.vat_rate', 10);
        $this->assertArrayNotHasKey('cost_price', $r->json('data.items.0'));
    }

    public function test_an_online_attempt_that_timed_out_replays_when_the_same_sale_arrives_as_offline(): void
    {
        $key = (string) Str::uuid();
        $online = $this->sale(['offline' => false]);
        unset($online['sold_at'], $online['sent_at'], $online['lines'][0]['unit_price'], $online['lines'][0]['vat_rate']);

        $first = $this->postSale($online, $key)->assertCreated()->json('data.id');
        $this->postSale($this->sale(), $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first);
        $this->assertSame(1, Order::count());
    }

    public function test_a_customer_added_offline_is_created_once_with_the_sales(): void
    {
        $new = ['new_customer' => ['name' => 'Lan', 'phone' => '+84 912 000 111'], 'customer_id' => null];

        $this->postSale($this->sale($new))->assertCreated()
            ->assertJsonPath('data.customer.name', 'Lan')
            ->assertJsonPath('data.needs_review', false);
        $this->postSale($this->sale($new))->assertCreated();

        $customer = Customer::query()->where('phone', '0912000111')->sole();
        $this->assertNotNull($customer->code);
        $this->assertSame(2, $customer->orders()->count());
    }

    public function test_a_known_phone_number_reuses_the_customer_and_flags_a_different_name(): void
    {
        $known = Customer::factory()->for($this->store->company)->create(['name' => 'Binh', 'phone' => '0912000111']);

        $this->postSale($this->sale(['new_customer' => ['name' => 'Lan', 'phone' => '0912000111']]))->assertCreated()
            ->assertJsonPath('data.customer.id', $known->id)
            ->assertJsonPath('data.review_flags', ['customer_matched']);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_a_bad_new_phone_never_refuses_an_offline_sale_but_refuses_an_online_one(): void
    {
        $new = ['new_customer' => ['name' => 'Lan', 'phone' => '12']];

        $this->postSale($this->sale($new))->assertCreated()
            ->assertJsonPath('data.customer', null)
            ->assertJsonPath('data.review_flags', ['customer_unavailable']);

        $online = $this->sale($new + ['offline' => false]);
        unset($online['sold_at'], $online['sent_at'], $online['lines'][0]['unit_price'], $online['lines'][0]['vat_rate']);
        $this->postSale($online)->assertStatus(422)->assertJsonValidationErrors('new_customer');
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_the_bodies_the_app_sends_online_then_offline_replay_the_same_order(): void
    {
        $key = (string) Str::uuid();
        $same = ['customer_id' => null, 'order_discount' => null, 'discount_approval_token' => null, 'new_customer' => ['name' => 'Lan', 'phone' => '0912000111']];
        $online = $this->sale($same + ['offline' => false]);
        unset($online['sold_at'], $online['sent_at'], $online['lines'][0]['unit_price'], $online['lines'][0]['vat_rate']);

        $first = $this->postSale($online, $key)->assertCreated()->json('data.id');
        $this->postSale($this->sale($same), $key)->assertOk()->assertJsonPath('data.id', $first);
        $this->assertSame(1, Customer::query()->count());
    }
}
