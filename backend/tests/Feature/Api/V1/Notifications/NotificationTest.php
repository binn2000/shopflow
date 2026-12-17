<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\InventoryTransactionType as T;
use App\Events\ManagementActivity;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\GoodsReceivedNotification;
use App\Notifications\LowStockNotification;
use App\Notifications\ManagementActivityNotification;
use App\Notifications\OrderCancelledNotification;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private User $cashier;

    private User $manager;

    private User $otherManager;

    private User $warehouse;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE', 'price' => 12000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 12)]);
        DB::table('inventories')->where('product_variant_id', $this->coke->id)->update(['low_stock_threshold' => 10]);

        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->otherManager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->warehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        $this->owner = $this->userWithRole(P::OWNER, $this->company); // sees every store of the company
    }

    private function sell(int $qty): Order
    {
        return app(Checkout::class)->execute($this->main, $this->cashier, (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => 12000 * $qty,
            'payments' => [['method' => 'cash', 'amount' => 12000 * $qty]],
        ])->order;
    }

    public function test_low_stock_reaches_the_people_who_can_restock_in_that_store(): void
    {
        Notification::fake();
        $branchWarehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->branch]);

        $this->sell(2); // 12 → 10 = threshold: crossing

        foreach ([$this->warehouse, $this->manager, $this->otherManager, $this->owner] as $user) {
            Notification::assertSentTo($user, LowStockNotification::class, function (LowStockNotification $n) use ($user) {
                $channels = $n->via($user);

                return $n->quantity === 10 && $n->threshold === 10 && $n->label === 'Coke' && $n->storeName === 'Main'
                    && in_array('database', $channels, true) && in_array('broadcast', $channels, true) && in_array('mail', $channels, true);
            });
        }
        Notification::assertNotSentTo($this->cashier, LowStockNotification::class); // cannot restock
        Notification::assertNotSentTo($branchWarehouse, LowStockNotification::class); // other store
        Notification::assertSentTimes(LowStockNotification::class, 4);
    }

    public function test_low_stock_fires_once_per_crossing_not_while_it_stays_low(): void
    {
        Notification::fake();

        $this->sell(1); // 12 → 11: still above
        Notification::assertNothingSent();

        $this->sell(1); // 11 → 10: crossing
        $this->sell(1); // 10 → 9: already low, no repeat
        Notification::assertSentTimes(LowStockNotification::class, 4);

        // Restock above the threshold, then fall again: a new crossing.
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 20)]); // 29
        $this->sell(20); // 29 → 9? 29-20=9 crosses (29 > 10, 9 <= 10)
        Notification::assertSentTimes(LowStockNotification::class, 8);
    }

    public function test_no_threshold_or_a_stock_increase_means_no_alert(): void
    {
        Notification::fake();
        DB::table('inventories')->update(['low_stock_threshold' => null]);

        $this->sell(12); // sells out, but no threshold is set
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 5)]);

        Notification::assertNothingSent();
    }

    public function test_a_cancellation_notifies_the_other_managers_but_not_the_canceller(): void
    {
        $order = $this->sell(1);
        Notification::fake();

        app(CancelOrder::class)->execute($order, $this->manager, 'Wrong item');

        foreach ([$this->otherManager, $this->owner] as $user) {
            Notification::assertSentTo($user, OrderCancelledNotification::class, fn (OrderCancelledNotification $n) => $n->orderCode === $order->code
                && $n->cancelledBy === $this->manager->name && $n->reason === 'Wrong item' && $n->total === 12000);
        }
        Notification::assertNotSentTo($this->manager, OrderCancelledNotification::class);
        Notification::assertNotSentTo($this->cashier, OrderCancelledNotification::class);
        Notification::assertNotSentTo($this->warehouse, OrderCancelledNotification::class);
    }

    public function test_receiving_goods_tells_the_purchase_order_creator(): void
    {
        $supplier = Supplier::factory()->for($this->company)->create();
        $po = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $this->manager, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 10, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($po, $this->manager);
        Notification::fake();

        app(ReceivePurchaseOrder::class)->execute($po, $this->warehouse, [['product_variant_id' => $this->coke->id, 'quantity' => 4]]);
        Notification::assertSentTo($this->manager, GoodsReceivedNotification::class, fn (GoodsReceivedNotification $n) => $n->status === 'partially_received'
            && $n->purchaseOrderCode === $po->code && $n->receivedBy === $this->warehouse->name);

        app(ReceivePurchaseOrder::class)->execute($po, $this->warehouse, [['product_variant_id' => $this->coke->id, 'quantity' => 6]]);
        Notification::assertSentTimes(GoodsReceivedNotification::class, 1);
        Notification::assertSentTo($this->manager, ManagementActivityNotification::class, fn (ManagementActivityNotification $n) => $n->kind() === 'purchase_order_received'
            && $n->payload()['purchase_order_id'] === $po->id);
        Notification::assertSentTo($this->otherManager, ManagementActivityNotification::class);
        Notification::assertSentTo($this->owner, ManagementActivityNotification::class);
        Notification::assertNotSentTo($this->warehouse, GoodsReceivedNotification::class);
    }

    public function test_receiving_your_own_order_uses_the_management_notification(): void
    {
        $supplier = Supplier::factory()->for($this->company)->create();
        $po = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $this->manager, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 3, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($po, $this->manager);
        Notification::fake();

        app(ReceivePurchaseOrder::class)->execute($po, $this->manager, [['product_variant_id' => $this->coke->id, 'quantity' => 3]]);

        Notification::assertNotSentTo($this->manager, GoodsReceivedNotification::class);
        Notification::assertSentTo($this->manager, ManagementActivityNotification::class);
    }

    public function test_management_activity_only_reaches_report_users_with_store_access(): void
    {
        Notification::fake();
        $branchManager = $this->userWithRole(P::MANAGER, $this->company, [$this->branch]);
        $otherCompany = Company::factory()->create();
        $otherOwner = $this->userWithRole(P::OWNER, $otherCompany);

        ManagementActivity::dispatch(
            $this->company->id,
            $this->main->id,
            'stock_adjusted',
            'Stock adjusted at Main',
            'ADJ-000001: 2 units removed, 0 added.',
            ['store_id' => $this->main->id, 'adjustment_id' => 1],
        );

        foreach ([$this->manager, $this->otherManager, $this->owner] as $recipient) {
            Notification::assertSentTo($recipient, ManagementActivityNotification::class, fn (ManagementActivityNotification $n) => $n->kind() === 'stock_adjusted'
                && $n->payload()['store_id'] === $this->main->id);
        }
        foreach ([$this->cashier, $this->warehouse, $branchManager, $otherOwner] as $excluded) {
            Notification::assertNotSentTo($excluded, ManagementActivityNotification::class);
        }
        Notification::assertSentTimes(ManagementActivityNotification::class, 3);
    }

    public function test_the_notification_payload_and_private_channel(): void
    {
        $n = new LowStockNotification(7, 'Main', 3, 'COKE', 'Coke', 9, 10);

        $this->assertSame("user.{$this->manager->id}", $this->manager->receivesBroadcastNotificationsOn());
        $this->assertSame('notification.created', $n->broadcastAs());
        $this->assertSame([
            'kind' => 'low_stock',
            'title' => 'Low stock: Coke',
            'body' => 'Coke (COKE) is down to 9 at Main (threshold 10).',
            'data' => ['store_id' => 7, 'product_variant_id' => 3, 'sku' => 'COKE'],
        ], $n->toArray($this->manager));
        $this->assertSame($n->toArray($this->manager), $n->toBroadcast($this->manager)->data);
        $this->assertSame('Low stock: Coke', $n->toMail($this->manager)->subject);
        $this->assertSame([10, 60, 300], $n->backoff());
        $this->assertSame(3, $n->tries);
    }

    public function test_api_lists_reads_and_counts_only_my_notifications(): void
    {
        $this->sell(2); // low stock → database rows for warehouse, both managers and the owner

        Sanctum::actingAs($this->manager);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $list = $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.kind', 'low_stock')
            ->assertJsonPath('data.items.0.title', 'Low stock: Coke')
            ->assertJsonPath('data.items.0.data.sku', 'COKE')
            ->assertJsonPath('data.items.0.read_at', null);
        $id = $list->json('data.items.0.id');

        // Someone else cannot read or mark it (404, same as a missing id).
        Sanctum::actingAs($this->otherManager);
        $this->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 1); // theirs is separate

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read_at', fn ($v) => $v !== null);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
        $this->getJson('/api/v1/notifications?unread=1')->assertJsonPath('data.meta.total', 0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.meta.total', 1);
        $this->postJson('/api/v1/notifications/not-a-real-id/read')->assertNotFound();
    }

    public function test_read_all_only_touches_my_notifications(): void
    {
        $this->sell(2); // crossing: one low-stock notification per recipient
        $order = $this->sell(1);
        app(CancelOrder::class)->execute($order, $this->owner, 'Customer left'); // manager + other manager hear about it

        Sanctum::actingAs($this->manager);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 2);

        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 2);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
        $this->postJson('/api/v1/notifications/read-all')->assertJsonPath('data.updated', 0); // nothing left

        Sanctum::actingAs($this->otherManager);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 2); // untouched
    }

    public function test_notifications_require_authentication(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
    }
}
