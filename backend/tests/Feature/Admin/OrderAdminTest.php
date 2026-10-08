<?php

namespace Tests\Feature\Admin;

use App\Actions\Orders\Checkout;
use App\Enums\InventoryTransactionType as T;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Support\Str;
use Livewire\Livewire;

class OrderAdminTest extends AdminTestCase
{
    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'price' => 10000])->defaultVariant;
        foreach ([$this->main, $this->branch] as $store) {
            app(InventoryService::class)->move($store, T::Purchase, [new StockLine($this->coke->id, 10)]);
        }
    }

    private function sell(Store $store, int $qty = 2): Order
    {
        return app(Checkout::class)->execute($store, $this->userWithRole(P::OWNER, $this->company), (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => $qty * 10000,
            'payments' => [['method' => 'cash', 'amount' => $qty * 10000]],
        ])->order;
    }

    private function qty(Store $s): int
    {
        return app(InventoryService::class)->quantity($s, $this->coke);
    }

    public function test_manager_sees_orders_of_assigned_stores_only(): void
    {
        $mine = $this->sell($this->main);
        $other = $this->sell($this->branch);

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_manager_cancels_an_order_and_stock_returns(): void
    {
        $order = $this->sell($this->main, 3);
        $this->assertSame(7, $this->qty($this->main));

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('cancel')
            ->callAction('cancel', ['reason' => 'Duplicate sale'])
            ->assertNotified('Order cancelled');

        $this->assertSame(10, $this->qty($this->main));
        $this->assertSame('cancelled', $order->fresh()->status->value);
        $this->assertSame('refunded', $order->payments()->first()->status->value);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('cancel');
    }

    public function test_reason_is_required_to_cancel(): void
    {
        $order = $this->sell($this->main);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('cancel', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertSame('completed', $order->fresh()->status->value);
    }
}
