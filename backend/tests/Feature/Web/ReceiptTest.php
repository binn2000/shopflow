<?php

namespace Tests\Feature\Web;

use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private function sale(Company $company, Store $store): Order
    {
        $coke = Product::factory()->for($company)->create(['name' => 'Coca-Cola', 'price' => 12000])->defaultVariant;
        app(InventoryService::class)->move($store, T::Purchase, [new StockLine($coke->id, 5)]);
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $company, [$store]));
        $id = $this->postJson("/api/v1/stores/{$store->id}/orders", [
            'lines' => [['product_variant_id' => $coke->id, 'quantity' => 2]],
            'expected_total' => 24000,
            'payments' => [['method' => 'cash', 'amount' => 50000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

        return Order::findOrFail($id);
    }

    public function test_the_receipt_shows_the_sale_and_needs_a_signed_in_user_with_access(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $store = Store::factory()->for($company)->create(['name' => 'Main Store', 'address' => '1 Le Loi', 'phone' => '0281234567']);
        $order = $this->sale($company, $store);
        $this->app['auth']->forgetGuards();

        $this->get("/receipts/{$order->id}")->assertRedirect('/admin/login'); // guests are sent to sign in

        $this->actingAs($this->userWithRole(P::MANAGER, $company, [$store]))
            ->get("/receipts/{$order->id}")
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Main Store')
            ->assertSee('1 Le Loi')
            ->assertSee('Coca-Cola')
            ->assertSee('24.000 ₫')
            ->assertSee('26.000 ₫'); // change

        // Another company's order does not exist for this user; a user of the company without store access is refused.
        $this->actingAs($this->userWithRole(P::MANAGER, Company::factory()->create(), []))->get("/receipts/{$order->id}")->assertNotFound();
        $this->actingAs($this->userWithRole(P::MANAGER, $company, []))->get("/receipts/{$order->id}")->assertForbidden();
    }

    public function test_the_receipt_follows_the_language_of_the_user(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $store = Store::factory()->for($company)->create();
        $order = $this->sale($company, $store);
        $this->app['auth']->forgetGuards();

        $manager = $this->userWithRole(P::MANAGER, $company, [$store]);

        $this->actingAs($manager)->get("/receipts/{$order->id}")
            ->assertOk()->assertSee('Thank you!')->assertSee('Cash')->assertSee('lang="en"', false);

        $manager->forceFill(['locale' => 'vi'])->save();
        $this->actingAs($manager)->get("/receipts/{$order->id}")
            ->assertOk()
            ->assertSee('Cảm ơn quý khách!')
            ->assertSee('Tiền mặt')
            ->assertSee('Tiền thừa')
            ->assertSee('TỔNG CỘNG')
            ->assertSee('lang="vi"', false)
            ->assertDontSee('Thank you!');
    }
}
