<?php

namespace Tests\Feature\Api\V1\Reports;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Orders\CreateOrderReturn;
use App\Enums\InventoryTransactionType as T;
use App\Enums\PaymentMethod;
use App\Jobs\WarmDashboardCache;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Reports\DashboardCache;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class DashboardCacheTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create();
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'price' => 12000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 50)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        Cache::flush();
    }

    private function sell(int $qty = 1): Order
    {
        return app(Checkout::class)->execute($this->main, $this->cashier, (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'expected_total' => 12000 * $qty,
            'payments' => [['method' => 'cash', 'amount' => 12000 * $qty]],
        ])->order;
    }

    private function dashboard(): array
    {
        Sanctum::actingAs($this->manager);

        return $this->getJson("/api/v1/stores/{$this->main->id}/dashboard")->assertOk()->json('data');
    }

    public function test_dashboard_is_computed_once_then_served_from_the_cache(): void
    {
        $key = DashboardCache::key($this->main);
        $this->assertFalse(Cache::has($key));

        $first = $this->dashboard();
        $this->assertTrue(Cache::has($key));
        $this->assertSame(0, $first['today']['orders_count']);

        // Whatever is cached is what the next request returns (no recomputation inside the TTL).
        $cached = Cache::get($key);
        $cached['today']['orders_count'] = 99;
        Cache::put($key, $cached, 60);
        $this->assertSame(99, $this->dashboard()['today']['orders_count']);
    }

    public function test_cache_key_is_per_store_and_per_local_day(): void
    {
        $today = now(config('reports.timezone'))->toDateString();

        $this->assertSame("dashboard:v1:store:{$this->main->id}:{$today}", DashboardCache::key($this->main));
        $this->assertNotSame(DashboardCache::key($this->main), DashboardCache::key($this->branch));

        $this->travel(2)->days();
        $this->assertNotSame("dashboard:v1:store:{$this->main->id}:{$today}", DashboardCache::key($this->main));
    }

    public function test_a_completed_sale_invalidates_the_dashboard_and_queues_a_warm_up(): void
    {
        Queue::fake();
        $this->dashboard();
        $this->assertTrue(Cache::has(DashboardCache::key($this->main)));

        $this->sell(2);

        $this->assertFalse(Cache::has(DashboardCache::key($this->main)));
        Queue::assertPushed(WarmDashboardCache::class, fn (WarmDashboardCache $job) => $job->storeId === $this->main->id);
        // The next read is fresh, never the stale pre-sale figures.
        $this->assertSame(24000, $this->dashboard()['today']['revenue']);
    }

    public function test_a_cancellation_invalidates_the_dashboard_too(): void
    {
        $order = $this->sell();
        Queue::fake();
        $this->assertSame(1, $this->dashboard()['today']['orders_count']);

        app(CancelOrder::class)->execute($order, $this->manager, 'Wrong item');

        $this->assertFalse(Cache::has(DashboardCache::key($this->main)));
        Queue::assertPushed(WarmDashboardCache::class, 1);
        $fresh = $this->dashboard();
        $this->assertSame(0, $fresh['today']['orders_count']);
        $this->assertSame(1, $fresh['today']['cancelled_count']);
    }

    public function test_a_return_invalidates_the_dashboard_and_shows_up_in_today(): void
    {
        $order = $this->sell(2);
        $this->dashboard(); // fills the cache with the sale only
        Queue::fake();
        $line = $order->items()->firstOrFail();

        app(CreateOrderReturn::class)->execute($order, $this->manager, [['order_item_id' => $line->id, 'quantity' => 1]], 'Wrong flavour', PaymentMethod::Cash);

        $this->assertFalse(Cache::has(DashboardCache::key($this->main)));
        Queue::assertPushed(WarmDashboardCache::class, fn (WarmDashboardCache $job) => $job->storeId === $this->main->id);

        Queue::fake([]); // let the next read recompute
        $today = $this->dashboard()['today'];
        $this->assertSame(24000, $today['revenue']);
        $this->assertSame(12000, $today['returns_amount']);
        $this->assertSame(12000, $today['revenue_after_returns']);
        $day = collect($this->dashboard()['last_7_days'])->last();
        $this->assertSame(12000, $day['returns_amount']);
        $this->assertSame(12000, $day['revenue_after_returns']);
    }

    public function test_the_warm_up_job_rebuilds_the_cache_and_is_idempotent(): void
    {
        $this->sell(3);
        Cache::flush();

        (new WarmDashboardCache($this->main->id))->handle();
        $first = Cache::get(DashboardCache::key($this->main));
        (new WarmDashboardCache($this->main->id))->handle(); // a duplicate run changes nothing
        $this->assertEquals($first, Cache::get(DashboardCache::key($this->main)));
        $this->assertSame(36000, $first['today']['revenue']);

        (new WarmDashboardCache(999999))->handle(); // store deleted meanwhile: nothing to do, no error
        $this->assertTrue(true);
    }

    public function test_the_warm_up_job_is_a_well_behaved_queue_job(): void
    {
        $job = new WarmDashboardCache(7);

        $this->assertSame(3, $job->tries);
        $this->assertSame([5, 30, 120], $job->backoff());
        $this->assertSame('7', $job->uniqueId());
        $this->assertSame(30, $job->uniqueFor);
        $this->assertTrue($job->afterCommit);
        $this->assertContains(ShouldBeUnique::class, class_implements($job));
        // A job still running must not be handed to a second worker.
        $this->assertGreaterThan($job->timeout, config('queue.connections.redis.retry_after'));
        $this->assertTrue(config('queue.connections.redis.after_commit'));
    }

    public function test_a_failed_warm_up_is_logged_without_throwing(): void
    {
        Log::spy();

        (new WarmDashboardCache(7))->failed(new RuntimeException('redis went away'));

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => $message === 'Dashboard cache warm-up failed'
                && $context['store_id'] === 7
                && $context['error'] === 'redis went away'
        );
    }

    public function test_the_dashboard_still_loads_when_the_cache_store_is_down(): void
    {
        $this->sell(2);
        Cache::partialMock()->shouldReceive('get')->andThrow(new RuntimeException('redis down'));

        $data = $this->dashboard();

        $this->assertSame(24000, $data['today']['revenue']); // computed directly
    }

    public function test_a_cache_write_failure_does_not_fail_the_request(): void
    {
        $this->sell();
        Cache::partialMock()->shouldReceive('put')->andThrow(new RuntimeException('redis down'));

        $this->assertSame(12000, $this->dashboard()['today']['revenue']);
    }

    public function test_a_cache_failure_never_breaks_a_sale(): void
    {
        Queue::fake();
        Cache::partialMock()->shouldReceive('forget')->andThrow(new RuntimeException('redis down'));

        $order = $this->sell(); // the sale commits and the response would be a normal 201

        $this->assertSame('completed', $order->fresh()->status->value);
        $this->assertSame(49, app(InventoryService::class)->quantity($this->main, $this->coke));
        Queue::assertNotPushed(WarmDashboardCache::class); // the listener gave up before queueing; the TTL bounds the staleness
    }
}
