<?php

namespace Tests\Feature\Admin;

use App\Enums\InventoryTransactionType as T;
use App\Enums\StockAdjustmentReason;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class StockAdjustmentAdminTest extends AdminTestCase
{
    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['sku' => 'MILK'])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 10)]);
    }

    private function qty(ProductVariant $v, Store $s): int
    {
        return app(InventoryService::class)->quantity($s, $v);
    }

    public function test_manager_creates_a_stock_count_with_mixed_lines(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreateStockAdjustment::class)
            ->fillForm([
                'store_id' => $this->main->id,
                'reason' => 'count',
                'items' => [
                    ['product_variant_id' => $this->coke->id, 'mode' => 'count', 'quantity' => 7],
                    ['product_variant_id' => $this->milk->id, 'mode' => 'change', 'quantity' => 4],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(7, $this->qty($this->coke, $this->main));
        $this->assertSame(4, $this->qty($this->milk, $this->main));
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(2, $adjustment->items()->count());
        $this->assertSame(7, $adjustment->items()->where('product_variant_id', $this->coke->id)->value('counted_quantity'));
    }

    public function test_insufficient_stock_is_notified_and_nothing_is_saved(): void
    {
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(CreateStockAdjustment::class)
            ->fillForm([
                'store_id' => $this->main->id,
                'reason' => 'damage',
                'items' => [['product_variant_id' => $this->coke->id, 'mode' => 'change', 'quantity' => -11]],
            ])
            ->call('create')
            ->assertNotified('Insufficient stock.');

        $this->assertSame(10, $this->qty($this->coke, $this->main));
        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_unassigned_store_id_is_rejected_server_side(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreateStockAdjustment::class)
            ->fillForm([
                'store_id' => $this->branch->id, // not in the options, but posted anyway
                'reason' => 'found',
                'items' => [['product_variant_id' => $this->milk->id, 'mode' => 'change', 'quantity' => 1]],
            ])
            ->call('create');

        $this->assertSame(0, $this->qty($this->milk, $this->branch));
        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_list_is_store_scoped_and_view_shows_lines(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $action = app(\App\Actions\Inventory\CreateStockAdjustment::class);
        $mainAdj = $action->execute($this->main, $owner, StockAdjustmentReason::Found, null, [['product_variant_id' => $this->milk->id, 'quantity_change' => 2]]);
        $branchAdj = $action->execute($this->branch, $owner, StockAdjustmentReason::Found, null, [['product_variant_id' => $this->milk->id, 'quantity_change' => 3]]);

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        Livewire::test(ListStockAdjustments::class)
            ->assertCanSeeTableRecords([$mainAdj])
            ->assertCanNotSeeTableRecords([$branchAdj]);
        Livewire::test(ViewStockAdjustment::class, ['record' => $mainAdj->getRouteKey()])
            ->assertSee($mainAdj->code)
            ->assertSee('MILK');

        $this->get("/admin/{$this->company->id}/stock-adjustments/{$mainAdj->id}/edit")->assertNotFound();
    }
}
