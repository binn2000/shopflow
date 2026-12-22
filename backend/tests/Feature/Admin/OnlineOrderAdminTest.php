<?php

namespace Tests\Feature\Admin;

use App\Actions\Storefront\PlaceOnlineOrder;
use App\Enums\InventoryTransactionType as T;
use App\Enums\OnlineOrderStatus;
use App\Filament\Resources\OnlineOrders\Pages\ListOnlineOrders;
use App\Filament\Resources\OnlineOrders\Pages\ViewOnlineOrder;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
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
}
