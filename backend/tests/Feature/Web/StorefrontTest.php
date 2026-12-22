<?php

namespace Tests\Feature\Web;

use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Enums\InventoryTransactionType as T;
use App\Enums\OnlineOrderStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OnlineOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function test_an_order_waits_for_staff_without_taking_stock(): void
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
}
