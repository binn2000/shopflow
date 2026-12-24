<?php

namespace Tests\Feature\Web;

use App\Actions\Cash\CloseCashShift;
use App\Actions\Cash\OpenCashShift;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Enums\InventoryTransactionType as T;
use App\Events\OnlineOrderChanged;
use App\Filament\Resources\DeliveryAreas\Pages\ManageDeliveryAreas;
use App\Filament\Resources\Exports\Pages\ListExports;
use App\Models\Company;
use App\Models\DeliveryArea;
use App\Models\Export;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Reports\ReportPeriod;
use App\Reports\SalesReport;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

/** Delivery areas and fee reporting, SePay transfers, cash alerts, web order events, admin bell and exports. */
class ShopExtrasTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Store $store;

    private Product $coke;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        $company = Company::factory()->create();
        $this->store = Store::factory()->for($company)->create();
        config([
            'storefront.store_id' => $this->store->id,
            'storefront.bank' => ['bin' => '970436', 'account' => '0123456789', 'name' => 'DEMO'],
            'storefront.sepay.api_key' => 'test-key',
        ]);
        $this->coke = Product::factory()->for($company)->create(['price' => 10000, 'vat_rate' => 10]);
        app(InventoryService::class)->move($this->store, T::Purchase, [new StockLine($this->coke->defaultVariant->id, 100)]);
        $this->manager = $this->userWithRole(P::MANAGER, $company, [$this->store]);
    }

    /** @param  array<string, mixed>  $over */
    private function order(array $over = [], int $quantity = 2): OnlineOrder
    {
        $uuid = (string) Str::uuid();
        $this->post('/shop/cart', ['variant' => $this->coke->defaultVariant->id, 'quantity' => $quantity]);
        $this->post('/shop/orders', $over + ['uuid' => $uuid, 'name' => 'Lan', 'phone' => '0912 000 111', 'address' => '1 Le Loi'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return OnlineOrder::query()->where('uuid', $uuid)->firstOrFail();
    }

    private function area(string $name, int $fee): DeliveryArea
    {
        $area = new DeliveryArea(['name' => $name, 'fee' => $fee, 'is_active' => true]);
        $area->company()->associate($this->store->company)->save();

        return $area;
    }

    /** @param  array<string, mixed>  $over */
    private function sepay(array $over = [], string $key = 'test-key')
    {
        return $this->postJson('/api/v1/webhooks/sepay', $over + [
            'id' => 1, 'accountNumber' => '0123456789', 'transferType' => 'in', 'transferAmount' => 20000, 'content' => 'x',
        ], ['Authorization' => "Apikey {$key}"]);
    }

    public function test_the_area_sets_the_delivery_fee_and_must_be_chosen(): void
    {
        $far = $this->area('Thu Duc', 35000);
        $this->post('/shop/cart', ['variant' => $this->coke->defaultVariant->id, 'quantity' => 1]);
        $this->get('/shop/cart')->assertSee('Thu Duc');

        $this->post('/shop/orders', ['uuid' => (string) Str::uuid(), 'name' => 'Lan', 'phone' => '0912000111', 'address' => 'a', 'fulfilment' => 'delivery'])
            ->assertSessionHasErrors('area_id');
        $this->assertSame(0, OnlineOrder::query()->count());

        $order = $this->order(['fulfilment' => 'delivery', 'area_id' => $far->id]);
        $this->assertSame(35000, $order->delivery_fee);
        $this->assertSame('Thu Duc', $order->delivery_area);
        $this->travel(2)->minutes(); // the order form is rate limited
        $this->assertSame(0, $this->order(['fulfilment' => 'delivery', 'area_id' => $far->id, 'phone' => '0912000222'], 30)->delivery_fee, 'free from the threshold');
        $this->assertSame(0, $this->order(['fulfilment' => 'pickup', 'phone' => '0912000333'])->delivery_fee);
    }

    public function test_the_delivery_fee_shows_in_the_sales_report_and_on_the_receipt(): void
    {
        $order = $this->order(['fulfilment' => 'delivery']);
        app(CompleteOnlineOrder::class)->execute($order, $this->manager);
        $sale = $order->refresh()->order;

        $summary = SalesReport::summary($this->store, ReportPeriod::lastDays(1));
        $this->assertSame(20000, $summary['delivery_fees']);
        $this->assertSame(20000, $summary['revenue'], 'goods only');

        $this->actingAs($this->manager)->get("/receipts/{$sale->id}")->assertOk()->assertSee('40.000');
        $this->actingAs($this->manager, 'sanctum')->getJson("/api/v1/stores/{$this->store->id}/orders/{$sale->id}")
            ->assertOk()->assertJsonPath('data.delivery_fee', 20000);
    }

    public function test_a_sepay_transfer_naming_the_order_confirms_it_once(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);
        $note = 'CT tu NGUYEN VAN A '.str_replace('-', '', (string) $order->code).' cam on';

        $this->sepay(['content' => $note])->assertOk()->assertExactJson(['success' => true]);
        $this->assertNotNull($order->refresh()->paid_at);
        $this->assertNull($order->paid_by);
        $this->assertDatabaseHas('payment_events', ['external_id' => '1', 'result' => 'confirmed', 'online_order_id' => $order->id]);

        $this->sepay(['content' => $note])->assertOk()->assertExactJson(['success' => true]);
        $this->assertDatabaseCount('payment_events', 1);
    }

    public function test_short_unknown_and_foreign_transfers_confirm_nothing_and_managers_are_told(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);
        $code = str_replace('-', '', (string) $order->code);

        $this->sepay(['id' => 2, 'content' => $code, 'transferAmount' => 19999])->assertOk();
        $this->sepay(['id' => 3, 'content' => 'no code here'])->assertOk();
        $this->sepay(['id' => 4, 'content' => $code, 'accountNumber' => '999'])->assertOk();
        $this->sepay(['id' => 5, 'content' => $code, 'transferType' => 'out'])->assertOk();

        $this->assertNull($order->refresh()->paid_at);
        $this->assertDatabaseHas('payment_events', ['external_id' => '2', 'result' => 'underpaid']);
        $this->assertDatabaseHas('payment_events', ['external_id' => '3', 'result' => 'unmatched']);
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertSame(2, $this->manager->notifications()->where('data->kind', 'payment_unmatched')->count());
    }

    public function test_the_sepay_endpoint_needs_the_key_and_does_not_exist_without_one(): void
    {
        $this->sepay(key: 'wrong')->assertUnauthorized();
        config(['storefront.sepay.api_key' => null]);
        $this->sepay(key: '')->assertNotFound();
        $this->assertDatabaseCount('payment_events', 0);
    }

    public function test_managers_hear_about_a_cash_drawer_difference_only_when_there_is_one(): void
    {
        $shift = app(OpenCashShift::class)->execute($this->store, $this->manager, 100000);
        app(CloseCashShift::class)->execute($shift, $this->manager, 90000, 'lost a note');
        $this->assertSame(1, $this->manager->notifications()->where('data->kind', 'cash_difference')->count());

        $second = app(OpenCashShift::class)->execute($this->store, $this->manager, 100000);
        app(CloseCashShift::class)->execute($second, $this->manager, 100000);
        $this->assertSame(1, $this->manager->notifications()->where('data->kind', 'cash_difference')->count());

        // The admin bell lists rows marked for Filament.
        $this->assertSame('filament', $this->manager->notifications()->first()->data['format']);
    }

    public function test_web_orders_are_announced_on_the_store_web_channel(): void
    {
        Event::fake([OnlineOrderChanged::class]);
        $order = $this->order();

        Event::assertDispatched(OnlineOrderChanged::class, fn (OnlineOrderChanged $e) => $e->onlineOrderId === $order->id
            && $e->broadcastOn()[0]->name === "private-web.{$this->store->id}");
    }

    public function test_the_admin_manages_delivery_areas_and_requests_exports(): void
    {
        Storage::fake((string) config('exports.disk'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->manager);
        Filament::setTenant($this->store->company);
        Filament::bootCurrentPanel();

        Livewire::test(ManageDeliveryAreas::class)->callAction('create', ['name' => 'Center', 'fee' => 15000])->assertHasNoActionErrors();
        $this->assertDatabaseHas('delivery_areas', ['name' => 'Center', 'company_id' => $this->store->company_id]);

        $today = ReportPeriod::today()->toDateString();
        Livewire::test(ListExports::class)
            ->callAction('newExport', ['type' => 'stock', 'store_id' => $this->store->id, 'from' => $today, 'to' => $today])
            ->assertHasNoActionErrors();
        $export = Export::query()->firstOrFail();
        $this->assertSame($this->manager->id, $export->user_id);
        Livewire::test(ListExports::class)->assertCanSeeTableRecords([$export])->callTableAction('download', $export)->assertRedirect();
    }
}
