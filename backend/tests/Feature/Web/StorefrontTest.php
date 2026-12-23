<?php

namespace Tests\Feature\Web;

use App\Actions\Cash\OpenCashShift;
use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Actions\Storefront\ConfirmOnlinePayment;
use App\Actions\Storefront\PlaceOnlineOrder;
use App\Cash\ShiftSummary;
use App\Enums\InventoryTransactionType as T;
use App\Enums\OnlineOrderStatus;
use App\Events\OnlineOrderPlaced;
use App\Exceptions\InsufficientStockException;
use App\Mail\OnlineOrderMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OnlineOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Storefront\VietQr;
use App\Support\Authorization\PermissionCatalog as P;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Store $store;

    private Product $coke;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        $company = Company::factory()->create();
        $this->store = Store::factory()->for($company)->create(['name' => 'Online Mart']);
        config(['storefront.store_id' => $this->store->id]);
        $this->coke = Product::factory()->for($company)->create(['name' => 'Coke', 'price' => 10000, 'vat_rate' => 10]);
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->coke->defaultVariant->id, 5)]);
        $this->manager = $this->userWithRole(P::MANAGER, $company, [$this->store]);
    }

    private function addToCart(int $quantity = 2): void
    {
        $this->post('/shop/cart', ['variant' => $this->coke->defaultVariant->id, 'quantity' => $quantity])->assertRedirect();
    }

    /** @param array<string, mixed> $over */
    private function placeOrder(array $over = [])
    {
        return $this->post('/shop/orders', $over + ['uuid' => (string) Str::uuid(), 'name' => 'Lan', 'phone' => '+84 912 000 111']);
    }

    private function stock(): int
    {
        return app(InventoryService::class)->quantity($this->store, $this->coke->defaultVariant);
    }

    public function test_the_shop_is_off_until_a_store_is_configured(): void
    {
        config(['storefront.store_id' => null]);
        $this->get('/shop')->assertNotFound();
        $this->get('/')->assertOk();
    }

    public function test_a_visitor_sees_only_products_on_sale_and_never_the_cost(): void
    {
        Product::factory()->for($this->coke->company)->create(['name' => 'Hidden', 'is_active' => false]);
        Product::factory()->for(Company::factory()->create())->create(['name' => 'Elsewhere']);
        $this->coke->defaultVariant->update(['cost_price' => 7777]);

        $this->get('/shop')->assertOk()->assertSee('Coke')->assertSee('10.000')->assertDontSee('Hidden')->assertDontSee('Elsewhere');
        $this->get("/shop/products/{$this->coke->id}")->assertOk()->assertDontSee('7.777')->assertDontSee('7777');
    }

    public function test_an_order_waits_for_staff_holding_stock_without_taking_it(): void
    {
        Notification::fake();
        $this->addToCart();

        $this->placeOrder()->assertRedirect();

        $order = OnlineOrder::query()->sole();
        $this->assertSame([OnlineOrderStatus::Pending, '0912000111', 20000], [$order->status, $order->phone, $order->total]);
        $this->assertSame(5, $this->stock());
        $this->assertSame(0, Order::count());
        $this->assertSame([], session('cart', []));
        $this->get("/shop/orders/{$order->uuid}")->assertOk()->assertSee($order->code)->assertDontSee('0912000111');
    }

    public function test_sending_the_form_twice_makes_one_order(): void
    {
        $this->addToCart();
        $uuid = (string) Str::uuid();

        $this->placeOrder(['uuid' => $uuid])->assertRedirect();
        $this->placeOrder(['uuid' => $uuid])->assertRedirect("/shop/orders/{$uuid}");

        $this->assertSame(1, OnlineOrder::count());
    }

    public function test_bad_input_bots_and_quantities_beyond_stock_are_refused(): void
    {
        $this->post('/shop/cart', ['variant' => $this->coke->defaultVariant->id, 'quantity' => 6])->assertSessionHasErrors('cart');
        $this->addToCart();
        $this->placeOrder(['phone' => '12'])->assertSessionHasErrors('phone');
        $this->placeOrder(['website' => 'spam'])->assertSessionHasErrors('website');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_one_phone_number_cannot_pile_up_orders(): void
    {
        config(['storefront.max_pending_per_phone' => 1]);
        $this->addToCart(1);
        $this->placeOrder()->assertRedirect();
        $this->addToCart(1);

        $this->placeOrder()->assertSessionHasErrors('phone');
    }

    public function test_staff_completing_an_order_records_the_sale_at_the_promised_price(): void
    {
        $this->addToCart();
        $this->placeOrder();
        $this->coke->defaultVariant->update(['price' => 15000]);

        app(CompleteOnlineOrder::class)->execute(OnlineOrder::query()->sole(), $this->manager);

        $sale = Order::query()->sole();
        $this->assertSame([20000, 'Lan'], [$sale->total, $sale->customer?->name]);
        $this->assertSame(3, $this->stock());
        $this->assertSame('0912000111', Customer::query()->sole()->phone);
        $order = OnlineOrder::query()->sole();
        $this->assertSame([OnlineOrderStatus::Completed, $sale->id], [$order->status, $order->order_id]);

        $this->expectException(ConflictHttpException::class);
        app(CancelOnlineOrder::class)->execute($order, $this->manager, 'late');
    }

    public function test_only_pictures_of_products_on_sale_are_served(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('products/1/a.png', 'img');
        $this->coke->update(['image_path' => 'products/1/a.png']);

        $this->get("/shop/products/{$this->coke->id}/image")->assertOk();
        $this->coke->update(['is_active' => false]);
        $this->get("/shop/products/{$this->coke->id}/image")->assertNotFound();
    }

    public function test_waiting_orders_hold_their_goods_from_the_till_and_other_buyers_until_they_expire(): void
    {
        $this->addToCart(4);
        $this->placeOrder()->assertRedirect();
        $line = [new StockLine($this->coke->defaultVariant->id, 2)];

        $this->post('/shop/cart', ['variant' => $this->coke->defaultVariant->id, 'quantity' => 2])->assertSessionHasErrors('cart');
        try {
            app(InventoryService::class)->move($this->store, T::Sale, $line);
            $this->fail('The till sold held goods.');
        } catch (InsufficientStockException $e) {
            $this->assertSame(1, $e->shortages[0]['available']);
        }

        $this->travel(25)->hours();
        app(InventoryService::class)->move($this->store, T::Sale, $line);
        $this->assertSame(3, $this->stock());

        $this->artisan('online-orders:expire')->assertSuccessful();
        $this->assertSame(OnlineOrderStatus::Cancelled, OnlineOrder::query()->sole()->status);
    }

    public function test_delivery_costs_a_fee_below_the_free_threshold_and_needs_an_address(): void
    {
        config(['storefront.delivery_fee' => 15000, 'storefront.free_delivery_from' => 30000]);
        $this->addToCart(2);
        $this->placeOrder(['fulfilment' => 'delivery'])->assertSessionHasErrors('address');
        $this->placeOrder(['fulfilment' => 'delivery', 'address' => '1 Le Loi'])->assertRedirect();
        $this->addToCart(3);
        $this->placeOrder(['fulfilment' => 'delivery', 'address' => '1 Le Loi'])->assertRedirect();

        $this->assertSame([15000, 0], OnlineOrder::query()->orderBy('id')->get()->pluck('delivery_fee')->all());
        $this->assertSame(35000, OnlineOrder::query()->oldest('id')->first()->amountDue());
    }

    public function test_cash_for_a_delivery_goes_into_the_open_drawer_and_the_sale_holds_goods_only(): void
    {
        config(['storefront.delivery_fee' => 15000]);
        $shift = app(OpenCashShift::class)->execute($this->store, $this->manager, 0, null);
        $this->addToCart(2);
        $this->placeOrder(['fulfilment' => 'delivery', 'address' => '1 Le Loi']);

        app(CompleteOnlineOrder::class)->execute(OnlineOrder::query()->sole(), $this->manager);

        $this->assertSame(20000, Order::query()->sole()->total);
        $this->assertSame(35000, ShiftSummary::for($shift->refresh())['expected_cash']);
    }

    public function test_a_transfer_is_confirmed_by_staff_before_the_goods_leave(): void
    {
        config(['storefront.bank' => ['bin' => '970436', 'account' => '0123456789', 'name' => 'SHOP']]);
        Mail::fake();
        $this->addToCart(2);
        $this->placeOrder(['payment_method' => 'bank_transfer', 'email' => 'Lan@Example.com'])->assertRedirect();
        $order = OnlineOrder::query()->sole();
        $this->get("/shop/orders/{$order->uuid}")->assertOk()->assertSee('data:image/svg+xml', false)->assertSee('0123456789');

        try {
            app(CompleteOnlineOrder::class)->execute($order, $this->manager);
            $this->fail('Handed over without payment.');
        } catch (ConflictHttpException) {
        }
        app(ConfirmOnlinePayment::class)->execute($order, $this->manager);
        $this->travel(48)->hours();
        $this->artisan('online-orders:expire');
        app(CompleteOnlineOrder::class)->execute($order->refresh(), $this->manager);

        $this->assertSame('bank_transfer', Order::query()->sole()->payments()->sole()->method->value);
        $this->assertSame(['placed', 'paid', 'completed'], Mail::queued(OnlineOrderMail::class)->map->kind->all());
        Mail::assertQueued(OnlineOrderMail::class, fn (OnlineOrderMail $m) => $m->hasTo('lan@example.com'));
    }

    public function test_transfer_is_refused_without_a_configured_bank_account(): void
    {
        $this->addToCart();
        $this->placeOrder(['payment_method' => 'bank_transfer'])->assertSessionHasErrors('payment_method');
    }

    public function test_the_mail_renders_and_carries_no_text_typed_into_the_form(): void
    {
        $this->addToCart();
        $this->placeOrder(['name' => 'Click evil.example', 'note' => 'spam', 'email' => 'a@example.com']);

        $html = (new OnlineOrderMail(OnlineOrder::query()->sole(), 'placed'))->render();

        $this->assertStringContainsString('Coke', $html);
        $this->assertStringNotContainsString('evil.example', $html);
    }

    public function test_a_failing_manager_notification_keeps_the_order_and_the_mail(): void
    {
        Mail::fake();
        Event::listen(OnlineOrderPlaced::class, fn () => throw new RuntimeException('broadcast down'));

        $this->addToCart();
        $this->placeOrder(['email' => 'lan@example.com'])->assertRedirect();

        $this->assertSame(1, OnlineOrder::query()->count());
        Mail::assertQueued(OnlineOrderMail::class);
    }

    public function test_sold_out_goods_say_so_in_the_list_and_the_cart(): void
    {
        $this->addToCart(2);
        $this->get('/shop')->assertOk()->assertDontSee(__('Out of stock', [], 'vi'));

        // Another buyer's waiting order holds everything.
        app(PlaceOnlineOrder::class)->execute($this->store, ['uuid' => (string) Str::uuid(), 'name' => 'An', 'phone' => '0912000222'], [$this->coke->defaultVariant->id => 5]);

        $this->get('/shop')->assertOk()->assertSee(__('Out of stock', [], 'vi'));
        $this->get("/shop/products/{$this->coke->id}")->assertSee(__('Out of stock', [], 'vi'))->assertDontSee(__('Add to cart', [], 'vi'));
        $this->get('/shop/cart')->assertSee(__('Out of stock', [], 'vi'))->assertSee('disabled');
    }

    public function test_the_vietqr_checksum_and_fields(): void
    {
        $this->assertSame('29B1', VietQr::crc('123456789'));
        $payload = VietQr::payload('970436', '0123456789', 35000, 'WEB000001');
        $this->assertStringStartsWith('000201010212', $payload);
        $this->assertStringContainsString('540535000', $payload);
        $this->assertSame(VietQr::crc(substr($payload, 0, -4)), substr($payload, -4));
    }

    public function test_store_staff_handle_web_orders_through_the_api(): void
    {
        $this->addToCart();
        $this->placeOrder();
        $id = OnlineOrder::query()->sole()->id;
        $base = "/api/v1/stores/{$this->store->id}/online-orders";
        $cashier = $this->userWithRole(P::CASHIER, $this->coke->company, [$this->store]);
        $warehouse = $this->userWithRole(P::WAREHOUSE, $this->coke->company, [$this->store]);

        $this->actingAs($warehouse, 'sanctum')->getJson($base)->assertForbidden();
        $this->actingAs($cashier, 'sanctum')->getJson("{$base}?status=pending")->assertOk()->assertJsonPath('data.items.0.amount_due', 20000);
        $this->actingAs($cashier, 'sanctum')->postJson("{$base}/{$id}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($cashier, 'sanctum')->postJson("{$base}/{$id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->actingAs($this->manager, 'sanctum')->postJson("{$base}/{$id}/cancel", ['reason' => 'x'])->assertStatus(409);
    }
}
