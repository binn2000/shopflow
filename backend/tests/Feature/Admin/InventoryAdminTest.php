<?php

namespace Tests\Feature\Admin;

use App\Enums\InventoryTransactionType as T;
use App\Filament\Resources\Inventories\Pages\ListInventories;
use App\Filament\Resources\InventoryTransactions\Pages\ListInventoryTransactions;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class InventoryAdminTest extends AdminTestCase
{
    private Store $main;

    private Store $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $variant = Product::factory()->for($this->company)->create()->defaultVariant;
        $service = app(InventoryService::class);
        $service->move($this->main, T::Purchase, [new StockLine($variant->id, 5)]);
        $service->move($this->branch, T::Purchase, [new StockLine($variant->id, 7)]);

        $foreignStore = Store::factory()->create();
        $foreignVariant = Product::factory()->for($foreignStore->company)->create()->defaultVariant;
        $service->move($foreignStore, T::Purchase, [new StockLine($foreignVariant->id, 1)]);
    }

    public function test_owner_sees_all_company_stock_but_no_other_company(): void
    {
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(ListInventories::class)
            ->assertCanSeeTableRecords(Inventory::where('company_id', $this->company->id)->get())
            ->assertCanNotSeeTableRecords(Inventory::where('company_id', '!=', $this->company->id)->get());
        Livewire::test(ListInventoryTransactions::class)
            ->assertCountTableRecords(2);
    }

    public function test_manager_only_sees_assigned_store(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(ListInventories::class)
            ->assertCanSeeTableRecords(Inventory::where('store_id', $this->main->id)->get())
            ->assertCanNotSeeTableRecords(Inventory::where('store_id', $this->branch->id)->get());
        Livewire::test(ListInventoryTransactions::class)
            ->assertCanSeeTableRecords(InventoryTransaction::where('store_id', $this->main->id)->get())
            ->assertCanNotSeeTableRecords(InventoryTransaction::where('store_id', $this->branch->id)->get());
    }

    public function test_stock_pages_are_read_only(): void
    {
        $this->actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->get("/admin/{$this->company->id}/inventories")->assertOk();
        $this->get("/admin/{$this->company->id}/inventory-transactions")->assertOk();
        $this->get("/admin/{$this->company->id}/inventories/create")->assertNotFound();
        $this->get("/admin/{$this->company->id}/inventory-transactions/create")->assertNotFound();
    }
}
