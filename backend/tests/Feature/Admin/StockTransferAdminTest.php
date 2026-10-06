<?php

namespace Tests\Feature\Admin;

use App\Actions\Inventory\SendStockTransfer;
use App\Enums\InventoryTransactionType as T;
use App\Filament\Resources\StockTransfers\Pages\CreateStockTransfer;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Filament\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class StockTransferAdminTest extends AdminTestCase
{
    private Store $main;

    private Store $branch;

    private Store $third;

    private ProductVariant $coke;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->third = Store::factory()->for($this->company)->create(['name' => 'Third']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE'])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 10)]);
    }

    private function qty(Store $s): int
    {
        return app(InventoryService::class)->quantity($s, $this->coke);
    }

    private function sendAsOwner(int $qty = 4): StockTransfer
    {
        return app(SendStockTransfer::class)->execute(
            $this->main, $this->branch, $this->userWithRole(P::OWNER, $this->company), null,
            [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
        );
    }

    public function test_manager_sends_from_an_assigned_store(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreateStockTransfer::class)
            ->fillForm([
                'from_store_id' => $this->main->id,
                'to_store_id' => $this->branch->id,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 3]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(7, $this->qty($this->main));
        $this->assertSame('in_transit', StockTransfer::firstOrFail()->status->value);
    }

    public function test_send_from_unassigned_store_and_shortage_are_refused(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(CreateStockTransfer::class)
            ->fillForm(['from_store_id' => $this->branch->id, 'to_store_id' => $this->third->id,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 1]]])
            ->call('create')
            ->assertHasFormErrors(['from_store_id']); // not among the options (server re-checks too)
        Livewire::test(CreateStockTransfer::class)
            ->fillForm(['from_store_id' => $this->main->id, 'to_store_id' => $this->branch->id,
                'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 11]]])
            ->call('create')
            ->assertNotified('Insufficient stock.');

        $this->assertDatabaseCount('stock_transfers', 0);
    }

    public function test_destination_receives_with_a_shortfall(): void
    {
        $transfer = $this->sendAsOwner(4);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->branch]));

        Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getRouteKey()])
            ->assertActionVisible('receive')
            ->assertActionHidden('cancel')
            ->callAction('receive', [
                'items' => [['product_variant_id' => $this->coke->id, 'quantity_sent' => 4, 'quantity_received' => 3]],
                'note' => 'one broken',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Transfer received');

        $this->assertSame(3, $this->qty($this->branch));
        $this->assertSame('received', $transfer->fresh()->status->value);
        $this->assertSame(1, $transfer->items()->first()->shortage());
    }

    public function test_source_can_cancel_and_stock_returns(): void
    {
        $transfer = $this->sendAsOwner(4);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->main]));

        Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getRouteKey()])
            ->assertActionHidden('receive')
            ->assertActionVisible('cancel')
            ->callAction('cancel', ['note' => 'not needed'])
            ->assertNotified('Transfer cancelled');

        $this->assertSame(10, $this->qty($this->main));
        $this->assertSame('cancelled', $transfer->fresh()->status->value);
    }

    public function test_list_shows_transfers_touching_the_users_stores_only(): void
    {
        $visible = $this->sendAsOwner(1);
        app(InventoryService::class)->move($this->third, T::Purchase, [new StockLine($this->coke->id, 5)]);
        $hidden = app(SendStockTransfer::class)->execute($this->third, $this->main, $this->userWithRole(P::OWNER, $this->company), null,
            [['product_variant_id' => $this->coke->id, 'quantity' => 1]]);
        $other = app(SendStockTransfer::class)->execute($this->third, $this->branch, $this->userWithRole(P::OWNER, $this->company), null,
            [['product_variant_id' => $this->coke->id, 'quantity' => 1]]);

        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$this->branch]));
        Livewire::test(ListStockTransfers::class)
            ->assertCanSeeTableRecords([$visible, $other])
            ->assertCanNotSeeTableRecords([$hidden]);
    }
}
