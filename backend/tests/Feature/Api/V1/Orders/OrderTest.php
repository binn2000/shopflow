<?php

namespace Tests\Feature\Api\V1\Orders;

use App\Enums\InventoryTransactionType as T;
use App\Events\OrderCancelled;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'price' => 10000])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 20)]);
        app(InventoryService::class)->move($this->branch, T::Purchase, [new StockLine($this->coke->id, 20)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main, $this->branch]);
    }

    private function sell(Store $store, int $qty = 2, ?Customer $customer = null): int
    {
        Sanctum::actingAs($this->cashier);

        return $this->postJson("/api/v1/stores/{$store->id}/orders", [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'customer_id' => $customer?->id,
            'expected_total' => $qty * 10000,
            'payments' => [['method' => 'bank_transfer', 'amount' => $qty * 10000, 'reference' => 'FT123']],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    }

    private function qty(Store $store): int
    {
        return app(InventoryService::class)->quantity($store, $this->coke);
    }

    public function test_list_is_store_scoped_and_filterable(): void
    {
        $customer = Customer::factory()->for($this->company)->create(['name' => 'Nguyễn Bình', 'phone' => '0987654321']);
        $a = $this->sell($this->main, 1, $customer);
        $b = $this->sell($this->main, 2);
        $this->sell($this->branch);

        $this->getJson("/api/v1/stores/{$this->main->id}/orders")
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.items.0.id', $b) // newest first
            ->assertJsonPath('data.items.0.items_count', 1)
            ->assertJsonPath('data.items.1.customer.name', 'Nguyễn Bình');

        $code = Order::find($a)->code;
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?q={$code}")->assertJsonPath('data.meta.total', 1);
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?q=Bình")->assertJsonPath('data.items.0.id', $a);
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?q=0987 654")->assertJsonPath('data.meta.total', 1);
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?q=nobody")->assertJsonPath('data.meta.total', 0);
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?status=cancelled")->assertJsonPath('data.meta.total', 0);
        $today = now()->toDateString();
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?date_from={$today}&date_to={$today}")->assertJsonPath('data.meta.total', 2);
        $this->getJson("/api/v1/stores/{$this->main->id}/orders?date_from=2020-01-01&date_to=2020-01-02")->assertJsonPath('data.meta.total', 0);
    }

    public function test_show_returns_items_and_payments_and_hides_other_stores_orders(): void
    {
        $id = $this->sell($this->main);
        $branchOrder = $this->sell($this->branch);

        $this->getJson("/api/v1/stores/{$this->main->id}/orders/{$id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.sku', 'COKE')
            ->assertJsonPath('data.payments.0.method', 'bank_transfer')
            ->assertJsonPath('data.payments.0.reference', 'FT123');

        $this->getJson("/api/v1/stores/{$this->main->id}/orders/{$branchOrder}")->assertNotFound();

        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]));
        $this->getJson("/api/v1/stores/{$this->main->id}/orders")->assertForbidden();
    }

    public function test_manager_cancel_returns_stock_and_refunds_payments(): void
    {
        Event::fake([OrderCancelled::class]);
        $id = $this->sell($this->main, 3);
        $this->assertSame(17, $this->qty($this->main));

        $manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        Sanctum::actingAs($manager);
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$id}/cancel", ['reason' => 'Customer changed mind'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'Customer changed mind')
            ->assertJsonPath('data.cancelled_by.id', $manager->id)
            ->assertJsonPath('data.payments.0.status', 'refunded');

        $this->assertSame(20, $this->qty($this->main));
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'sale_return', 'quantity_change' => 3, 'reference_type' => 'order', 'reference_id' => $id,
        ]);
        Event::assertDispatched(OrderCancelled::class);

        // Second cancel: conflict, stock not returned twice.
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$id}/cancel", ['reason' => 'again'])->assertStatus(409);
        $this->assertSame(20, $this->qty($this->main));
    }

    public function test_cancel_rules(): void
    {
        $id = $this->sell($this->main);

        Sanctum::actingAs($this->cashier);
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$id}/cancel", ['reason' => 'x'])->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::MANAGER, $this->company, [$this->main, $this->branch]));
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$id}/cancel")->assertJsonValidationErrors(['reason']);
        $this->postJson("/api/v1/stores/{$this->branch->id}/orders/{$id}/cancel", ['reason' => 'x'])->assertNotFound();

        $this->assertSame('completed', Order::find($id)->status->value);
    }

    public function test_orders_cannot_be_deleted(): void
    {
        $id = $this->sell($this->main);

        $this->expectException(\LogicException::class);
        Order::find($id)->delete();
    }
}
