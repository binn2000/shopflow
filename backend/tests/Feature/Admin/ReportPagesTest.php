<?php

namespace Tests\Feature\Admin;

use App\Actions\Orders\Checkout;
use App\Enums\InventoryTransactionType as T;
use App\Filament\Pages\Reports\PurchaseReportPage;
use App\Filament\Pages\Reports\SalesReportPage;
use App\Filament\Pages\Reports\StockReportPage;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Support\Str;
use Livewire\Livewire;

class ReportPagesTest extends AdminTestCase
{
    public function test_the_sales_report_shows_the_same_numbers_as_the_api(): void
    {
        $main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'name' => 'Coca-Cola', 'price' => 12000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($main, T::Purchase, [new StockLine($coke->id, 10)]);
        $manager = $this->userWithRole(P::MANAGER, $this->company, [$main]);
        app(Checkout::class)->execute($main, $this->userWithRole(P::CASHIER, $this->company, [$main]), (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $coke->id, 'quantity' => 2]],
            'expected_total' => 24000,
            'payments' => [['method' => 'cash', 'amount' => 24000]],
        ]);
        $this->loginToPanel($manager);

        Livewire::test(SalesReportPage::class)
            ->assertSee('24.000 ₫')      // revenue
            ->assertSee('1 orders')
            ->assertSee('Coca-Cola')     // best seller
            ->assertSee('Cash')          // payment method
            ->set('from', '2026-10-09')->set('to', '2026-10-01')
            ->assertSee('The end date must not be before the start date.');
    }

    public function test_purchases_and_stock_reports_render_for_the_store(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'name' => 'Coca-Cola', 'cost_price' => 7000])->defaultVariant;
        app(InventoryService::class)->move($main, T::Purchase, [new StockLine($coke->id, 2)]);
        Inventory::query()->where('store_id', $main->id)->update(['low_stock_threshold' => 5]);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company, [$main]));

        Livewire::test(PurchaseReportPage::class)->assertSee('Still expected')->assertSee('Nothing was received in this period.');
        Livewire::test(StockReportPage::class)->assertSee('14.000 ₫')->assertSee('Coca-Cola')->assertSee('Low on stock');
    }

    public function test_only_users_with_reports_view_see_the_pages_and_only_their_stores(): void
    {
        $mine = Store::factory()->for($this->company)->create(['name' => 'Mine']);
        Store::factory()->for($this->company)->create(['name' => 'Not mine']);
        $this->loginToPanel($this->userWithRole(P::CASHIER, $this->company, [$mine]));
        $this->assertFalse(SalesReportPage::canAccess());
        $this->assertFalse(StockReportPage::canAccess());

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$mine]));
        $this->assertTrue(SalesReportPage::canAccess());
        Livewire::test(SalesReportPage::class)->assertSee('Mine')->assertDontSee('Not mine');
    }
}
