<?php

namespace Tests\Feature\Api\V1\Realtime;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Enums\InventoryTransactionType as T;
use App\Events\OrderCancelled;
use App\Events\OrderCompleted;
use App\Events\StockChanged;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private const KEY = 'test-app-key';

    private const SECRET = 'test-app-secret';

    private Company $company;

    private Store $main;

    private Store $branch;

    private User $manager;

    private User $cashier;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $variant = Product::factory()->for($this->company)->create(['price' => 12000, 'vat_rate' => 10])->defaultVariant;
        $this->variantId = $variant->id;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($variant->id, 20)]);
    }

    /** Signing channel auth needs a real broadcaster; phpunit.xml runs with the `null` one. */
    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => self::KEY,
            'broadcasting.connections.reverb.secret' => self::SECRET,
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
        ]);
        app(BroadcastManager::class)->forgetDrivers();
        // Channels register on the driver that exists when routes/channels.php loads (the `null` one here).
        require base_path('routes/channels.php');
    }

    private function auth(string $channel, ?User $as = null): TestResponse
    {
        if ($as !== null) {
            Sanctum::actingAs($as);
        }

        return $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }

    private function sell(int $qty = 1): Order
    {
        return app(Checkout::class)->execute($this->main, $this->cashier, (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $this->variantId, 'quantity' => $qty]],
            'expected_total' => 12000 * $qty,
            'payments' => [['method' => 'cash', 'amount' => 12000 * $qty]],
        ])->order;
    }

    public function test_the_app_learns_whether_realtime_is_on(): void
    {
        Sanctum::actingAs($this->cashier);

        $this->getJson('/api/v1/realtime/config')->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.key', null);

        $this->useReverb();
        $this->getJson('/api/v1/realtime/config')->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.key', self::KEY)
            ->assertJsonPath('data.scheme', 'http')
            ->assertJsonPath('data.port', 8080)
            ->assertJsonMissingPath('data.secret');
    }

    public function test_the_realtime_config_requires_a_signed_in_user(): void
    {
        $this->getJson('/api/v1/realtime/config')->assertUnauthorized();
    }

    public function test_a_user_may_only_join_their_own_channel(): void
    {
        $this->useReverb();

        $res = $this->auth("private-user.{$this->manager->id}", $this->manager)->assertOk();
        $expected = self::KEY.':'.hash_hmac('sha256', "1234.5678:private-user.{$this->manager->id}", self::SECRET);
        $this->assertSame($expected, $res->json('auth')); // the Pusher signature Reverb checks

        $this->auth("private-user.{$this->cashier->id}", $this->manager)->assertForbidden();
    }

    public function test_store_channels_need_reports_view_and_access_to_the_store(): void
    {
        $this->useReverb();
        $otherCompanyStore = Store::factory()->create();
        $owner = $this->userWithRole(P::OWNER, $this->company); // access_all

        $this->auth("private-store.{$this->main->id}", $this->manager)->assertOk();
        $this->auth("private-store.{$this->branch->id}", $owner)->assertOk();
        $this->auth("private-store.{$this->main->id}", $this->cashier)->assertForbidden(); // no reports.view
        $this->auth("private-store.{$this->branch->id}", $this->manager)->assertForbidden(); // not assigned
        $this->auth("private-store.{$otherCompanyStore->id}", $owner)->assertForbidden(); // other company
        $this->auth('private-store.999999', $owner)->assertForbidden(); // missing
        $this->auth('private-unknown.1', $owner)->assertForbidden(); // unknown channel
    }

    public function test_channel_auth_needs_a_bearer_token(): void
    {
        $this->useReverb();

        $this->auth("private-user.{$this->manager->id}")->assertUnauthorized();
    }

    public function test_completed_and_cancelled_orders_are_broadcast_to_the_store_channel(): void
    {
        $order = $this->sell(2);
        $completed = new OrderCompleted($order);
        $cancelled = new OrderCancelled($order);

        $channels = array_map(fn (PrivateChannel $c) => $c->name, $completed->broadcastOn());
        $this->assertSame(["private-store.{$this->main->id}"], $channels);
        $this->assertSame('order.completed', $completed->broadcastAs());
        $this->assertSame('order.cancelled', $cancelled->broadcastAs());
        $this->assertSame([
            'store_id' => $this->main->id,
            'order_id' => $order->id,
            'code' => $order->code,
            'total' => 24000,
        ], $completed->broadcastWith()); // no customer, items or payment details
    }

    public function test_a_sale_and_a_cancellation_queue_a_broadcast_after_commit(): void
    {
        Queue::fake();

        $order = $this->sell();
        Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job) => $job->event instanceof OrderCompleted);

        app(CancelOrder::class)->execute($order, $this->manager, 'Wrong item');
        Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job) => $job->event instanceof OrderCancelled);
    }

    public function test_notifications_are_pushed_live_to_the_users_private_channel(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        DB::table('inventories')->update(['low_stock_threshold' => 19]);

        $this->sell(); // 20 → 19: low stock for the manager

        Event::assertDispatched(BroadcastNotificationCreated::class, function (BroadcastNotificationCreated $e) {
            if (! $e->notifiable->is($this->manager)) {
                return false;
            }

            return $e->broadcastAs() === 'notification.created'
                && array_map(fn (PrivateChannel $c) => $c->name, $e->broadcastOn()) === ["private-user.{$this->manager->id}"]
                && $e->broadcastWith()['kind'] === 'low_stock';
        });
    }

    public function test_stock_channel_needs_inventory_view_and_access_to_the_store(): void
    {
        $this->useReverb();
        $warehouse = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        $other = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->branch]);

        $this->auth("private-stock.{$this->main->id}", $warehouse)->assertOk();
        $this->auth("private-stock.{$this->main->id}", $other)->assertForbidden(); // not assigned to Main
        $this->auth("private-stock.{$this->main->id}", $this->userWithRole(P::MANAGER, $this->company, [$this->branch]))->assertForbidden();
    }

    public function test_every_stock_movement_broadcasts_after_commit(): void
    {
        Queue::fake();

        $this->sell(); // a sale takes stock

        Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job) {
            return $job->event instanceof StockChanged
                && $job->event->storeId === $this->main->id
                && $job->event->type === 'sale'
                && $job->event->variantIds === [$this->variantId];
        });
    }
}
