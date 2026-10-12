<?php

namespace Tests\Feature\Admin;

use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Filament\Pages\SupplierPayablesPage;
use App\Models\Product;
use App\Models\Store;
use App\Models\Supplier;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class SupplierPayablesPageTest extends AdminTestCase
{
    private function receive(Supplier $supplier, Store $store): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company, [$store]);
        $coke = Product::factory()->for($this->company)->create()->defaultVariant;
        $po = app(CreatePurchaseOrder::class)->execute($store, $supplier, $owner, [
            'items' => [['product_variant_id' => $coke->id, 'quantity' => 10, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($po, $owner);
        app(ReceivePurchaseOrder::class)->execute($po, $owner, [['product_variant_id' => $coke->id, 'quantity' => 10]]);
    }

    public function test_the_owner_sees_what_is_owed_and_records_a_payment(): void
    {
        $store = Store::factory()->for($this->company)->create();
        $supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $this->receive($supplier, $store);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company, [$store]));

        Livewire::test(SupplierPayablesPage::class)
            ->assertSee('Coca-Cola VN')
            ->assertSee('70.000 ₫')
            ->callAction('pay', ['amount' => 30000, 'method' => 'cash', 'paid_at' => now()->toDateString()], ['supplier' => $supplier->id])
            ->assertNotified('Payment recorded')
            ->assertSee('40.000 ₫');

        // More than is owed is refused and changes nothing.
        Livewire::test(SupplierPayablesPage::class)
            ->callAction('pay', ['amount' => 40001, 'method' => 'cash', 'paid_at' => now()->toDateString()], ['supplier' => $supplier->id]);
        $this->assertDatabaseCount('supplier_payments', 1);
    }

    public function test_access_follows_the_payables_permissions(): void
    {
        $this->loginToPanel($this->userWithRole(P::WAREHOUSE, $this->company));
        $this->assertFalse(SupplierPayablesPage::canAccess());

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company));
        $this->assertTrue(SupplierPayablesPage::canAccess());
    }
}
