<?php

namespace Tests\Feature\Admin;

use App\Actions\Storefront\PlaceOnlineOrder;
use App\Enums\InventoryTransactionType as T;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\OnlineOrders\Pages\ListOnlineOrders;
use App\Filament\Resources\OnlineOrders\Pages\ViewOnlineOrder;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\StockConflicts\Pages\ListStockConflicts;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Storefront\StockConflicts;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

class OnlineOrderAdminTest extends AdminTestCase
{
    private function webOrder(Store $store): OnlineOrder
    {
        $coke = Product::factory()->for($this->company)->create(['price' => 10000])->defaultVariant;
        app(InventoryService::class)->move($store, T::Purchase, [new StockLine($coke->id, 3)]);

        return app(PlaceOnlineOrder::class)->execute($store, ['uuid' => (string) Str::uuid(), 'name' => 'Lan', 'phone' => '0912000111'], [$coke->id => 1]);
    }

    public function test_a_manager_sees_web_orders_of_their_stores_and_sells_one(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $mine = $this->webOrder($main);
        $other = $this->webOrder(Store::factory()->for($this->company)->create());
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(ListOnlineOrders::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
        Livewire::test(ViewOnlineOrder::class, ['record' => $mine->getRouteKey()])
            ->callAction('complete')
            ->assertActionHidden('complete');

        $this->assertSame(OnlineOrderStatus::Completed, $mine->refresh()->status);
        $this->assertNotNull($mine->order_id);
    }

    public function test_a_web_order_is_cancelled_with_a_reason(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $order = $this->webOrder($main);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(ViewOnlineOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('cancel', ['reason' => 'No answer']);

        $this->assertSame('No answer', $order->refresh()->cancel_reason);
    }

    public function test_a_manager_uploads_a_product_picture_and_it_is_stored_privately(): void
    {
        Storage::fake('local');
        $product = Product::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['image_path' => UploadedFile::fake()->image('coke.png', 200, 200)])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = (string) $product->refresh()->image_path;
        $this->assertStringStartsWith("products/{$this->company->id}/", $path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_a_paid_cancelled_order_shows_its_journal_and_takes_a_refund(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $order = $this->webOrder($main);
        $order->forceFill(['payment_method' => PaymentMethod::BankTransfer, 'paid_at' => now()])->save();
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(ViewOnlineOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('cancel', ['reason' => 'No courier'])
            ->assertSee('Hold journal')
            ->callAction('refund', ['method' => 'bank_transfer', 'note' => 'FT123']);

        $this->assertSame('FT123', $order->refresh()->refund_note);
        Livewire::test(ListOnlineOrders::class)->filterTable('follow_up', 'refund_due')->assertCanNotSeeTableRecords([$order]);
    }

    public function test_a_manager_resolves_a_conflict_once_the_shelf_covers_it(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $order = $this->webOrder($main);
        $variant = $order->items()->value('product_variant_id');
        app(InventoryService::class)->move($main, T::Sale, [new StockLine($variant, 3)], allowNegative: true);
        $conflict = app(StockConflicts::class)->detect($main, [$variant], 'offline_oversold')[0];
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(ListStockConflicts::class)->assertCanSeeTableRecords([$conflict])
            ->callTableAction('resolve', $conflict, ['note' => 'too early']);
        $this->assertNull($conflict->refresh()->resolved_at);

        app(InventoryService::class)->move($main, T::Purchase, [new StockLine($variant, 2)]);
        Livewire::test(ListStockConflicts::class)->callTableAction('resolve', $conflict, ['note' => 'Delivery arrived']);
        $this->assertNotNull($conflict->refresh()->resolved_at);
    }
}
