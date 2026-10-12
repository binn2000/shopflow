<?php

namespace Tests\Feature\Api\V1\Customers;

use App\Actions\Orders\CreateOrderReturn;
use App\Enums\InventoryTransactionType as T;
use App\Enums\PaymentMethod;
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
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CustomerHistoryTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private Customer $customer;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['price' => 10000])->defaultVariant;
        foreach ([$this->main, $this->branch] as $store) {
            app(InventoryService::class)->move($store, T::Purchase, [new StockLine($this->coke->id, 50)]);
        }
        $this->customer = Customer::factory()->for($this->company)->create(['name' => 'An']);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main, $this->branch]);
    }

    private function sell(Store $store, int $qty, ?Customer $customer): Order
    {
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$store]);
        Sanctum::actingAs($cashier);
        $id = $this->postJson("/api/v1/stores/{$store->id}/orders", [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'customer_id' => $customer?->id,
            'expected_total' => $qty * 10000,
            'payments' => [['method' => 'cash', 'amount' => $qty * 10000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

        return Order::findOrFail($id);
    }

    public function test_history_lists_the_customers_orders_across_stores_with_a_summary(): void
    {
        $a = $this->sell($this->main, 2, $this->customer);
        $this->sell($this->branch, 1, $this->customer);
        $this->sell($this->main, 5, null); // walk-in
        $this->sell($this->main, 1, Customer::factory()->for($this->company)->create()); // someone else
        app(CreateOrderReturn::class)->execute($a, $this->manager, [['order_item_id' => $a->items()->first()->id, 'quantity' => 1]], 'x', PaymentMethod::Cash);
        $c = $this->sell($this->main, 3, $this->customer);
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/stores/{$this->main->id}/orders/{$c->id}/cancel", ['reason' => 'x'])->assertOk();

        $this->getJson("/api/v1/customers/{$this->customer->id}/orders")
            ->assertOk()
            ->assertJsonPath('data.meta.total', 3)
            ->assertJsonPath('data.items.0.id', $c->id) // newest first
            ->assertJsonPath('data.items.0.status', 'cancelled')
            ->assertJsonPath('data.items.2.returned_total', 10000)
            ->assertJsonPath('data.items.1.store.id', $this->branch->id);
        $this->getJson("/api/v1/customers/{$this->customer->id}/orders?status=completed")->assertJsonPath('data.meta.total', 2);

        // 20,000 + 10,000 completed − 10,000 returned; the cancelled order is not spending.
        $this->getJson("/api/v1/customers/{$this->customer->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.orders_count', 2)
            ->assertJsonPath('data.cancelled_count', 1)
            ->assertJsonPath('data.total_spent', 20000)
            ->assertJsonPath('data.returned_total', 10000)
            ->assertJsonPath('data.average_order_value', 15000);
    }

    public function test_only_orders_of_accessible_stores_are_visible(): void
    {
        $this->sell($this->main, 1, $this->customer);
        $this->sell($this->branch, 4, $this->customer);

        Sanctum::actingAs($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        $this->getJson("/api/v1/customers/{$this->customer->id}/orders")->assertJsonPath('data.meta.total', 1);
        $this->getJson("/api/v1/customers/{$this->customer->id}/summary")->assertJsonPath('data.total_spent', 10000);
    }

    public function test_permissions_and_company_scope(): void
    {
        $this->sell($this->main, 1, $this->customer);

        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]));
        $this->getJson("/api/v1/customers/{$this->customer->id}/orders")->assertForbidden(); // no customers.view

        $foreign = Company::factory()->create();
        Sanctum::actingAs($this->userWithRole(P::MANAGER, $foreign, []));
        $this->getJson("/api/v1/customers/{$this->customer->id}/orders")->assertNotFound();
        $this->getJson("/api/v1/customers/{$this->customer->id}/summary")->assertNotFound();
    }
}
