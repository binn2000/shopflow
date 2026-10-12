<?php

namespace Tests\Feature\Admin;

use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder as CreatePurchaseOrderPage;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\InventoryService;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class PurchasingAdminTest extends AdminTestCase
{
    private Store $main;

    private Store $branch;

    private Supplier $supplier;

    private ProductVariant $coke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
    }

    private function ordered(Store $store, int $qty = 10): PurchaseOrder
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $po = app(CreatePurchaseOrder::class)->execute($store, $this->supplier, $owner, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty, 'unit_cost' => 7000]],
        ]);

        return app(ChangePurchaseOrderStatus::class)->place($po, $owner);
    }

    public function test_supplier_names_are_unique_in_the_tenant(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company));

        Livewire::test(CreateSupplier::class)
            ->fillForm(['name' => 'Coca-Cola VN'])
            ->call('create')
            ->assertHasFormErrors(['name']);
        Livewire::test(CreateSupplier::class)
            ->fillForm(['name' => 'Vinamilk', 'phone' => '+84 28 1234 5678'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('02812345678', Supplier::where('name', 'Vinamilk')->value('phone'));
    }

    public function test_manager_creates_edits_and_places_a_draft(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreatePurchaseOrderPage::class)
            ->fillForm([
                'store_id' => $this->main->id,
                'supplier_id' => $this->supplier->id,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 12, 'unit_cost' => 7000]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame('draft', $po->status->value);
        $this->assertSame(84000, $po->total);

        $edit = Livewire::test(EditPurchaseOrder::class, ['record' => $po->getRouteKey()]);
        $this->assertEquals( // the draft's lines are loaded into the repeater
            [['product_variant_id' => $this->coke->id, 'quantity' => 12, 'unit_cost' => 7000]],
            array_values($edit->get('data.items')),
        );
        $edit->fillForm(['items' => [['product_variant_id' => $this->coke->id, 'quantity' => 20, 'unit_cost' => 6900]]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(138000, $po->fresh()->total);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertActionVisible('place')
            ->assertActionHidden('receive')
            ->callAction('place')
            ->assertNotified('Purchase order placed');
        $this->assertSame('ordered', $po->fresh()->status->value);
    }

    public function test_cannot_create_for_an_unassigned_store(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreatePurchaseOrderPage::class)
            ->fillForm([
                'store_id' => $this->branch->id,
                'supplier_id' => $this->supplier->id,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1, 'unit_cost' => 1]],
            ])
            ->call('create');

        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_receive_action_adds_stock_and_partial_receipt_can_be_closed(): void
    {
        $po = $this->ordered($this->main, 10);
        $manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->loginToPanel($manager);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertActionVisible('receive')
            ->assertActionHidden('close')
            ->callAction('receive', [
                'items' => [['product_variant_id' => $this->coke->id, 'remaining' => 10, 'quantity' => 6, 'unit_cost' => 7300]],
                'note' => 'Truck 1',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Goods received');

        $this->assertSame(6, app(InventoryService::class)->quantity($this->main, $this->coke));
        $this->assertSame(7300, $this->coke->fresh()->cost_price);
        $this->assertSame('partially_received', $po->fresh()->status->value);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertActionHidden('cancel')
            ->callAction('close', ['reason' => 'Rest not available'])
            ->assertNotified('Purchase order closed');
        $this->assertSame('closed', $po->fresh()->status->value);
    }

    public function test_goods_can_be_returned_to_the_supplier_after_receiving(): void
    {
        $po = $this->ordered($this->main, 10);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertActionHidden('returnGoods') // nothing received yet
            ->callAction('receive', [
                'items' => [['product_variant_id' => $this->coke->id, 'remaining' => 10, 'quantity' => 6, 'unit_cost' => 7300]],
            ]);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertActionVisible('returnGoods')
            ->callAction('returnGoods', [
                'items' => [['product_variant_id' => $this->coke->id, 'returnable' => 6, 'quantity' => 2]],
                'reason' => 'Damaged cans',
            ])
            ->assertNotified('Goods returned to the supplier');

        $this->assertSame(4, app(InventoryService::class)->quantity($this->main, $this->coke));
        $this->assertSame(14600, (int) \DB::table('supplier_returns')->sum('total'));
        $this->assertSame(2, $po->items()->first()->quantity_returned);
    }

    public function test_list_is_store_scoped(): void
    {
        $mine = $this->ordered($this->main);
        $other = $this->ordered($this->branch);

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        Livewire::test(ListPurchaseOrders::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }
}
