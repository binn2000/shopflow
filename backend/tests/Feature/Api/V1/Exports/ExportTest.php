<?php

namespace Tests\Feature\Api\V1\Exports;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Enums\ExportStatus;
use App\Enums\InventoryTransactionType as T;
use App\Exports\CsvWriter;
use App\Jobs\GenerateExport;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Export;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\ExportReadyNotification;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class ExportTest extends TestCase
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
        Storage::fake('local');
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['code' => 'MAIN']);
        $this->branch = Store::factory()->for($this->company)->create();
        $this->coke = Product::factory()->for($this->company)->create(['name' => 'Coke', 'sku' => 'COKE', 'price' => 12000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 100)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
    }

    private function url(?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->main)->id.'/exports';
    }

    private function sell(int $qty = 1, ?Customer $customer = null, string $method = 'cash'): Order
    {
        return app(Checkout::class)->execute($this->main, $this->cashier, (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $this->coke->id, 'quantity' => $qty]],
            'customer_id' => $customer?->id,
            'expected_total' => 12000 * $qty,
            'payments' => [['method' => $method, 'amount' => 12000 * $qty]],
        ])->order;
    }

    /** @return list<list<string>> the data rows of a stored export (BOM and header removed) */
    private function csv(Export $export): array
    {
        $raw = Storage::disk('local')->get((string) $export->file_path);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $raw, 'UTF-8 BOM for Excel');
        $lines = array_map('str_getcsv', array_filter(explode("\n", substr($raw, 3))));

        return array_map(fn ($l) => array_map('strval', $l), $lines);
    }

    private function request(string $type, array $query = [], ?User $as = null): TestResponse
    {
        Sanctum::actingAs($as ?? $this->manager);

        return $this->postJson($this->url(), ['type' => $type] + $query);
    }

    public function test_a_stock_export_goes_from_request_to_download(): void
    {
        $res = $this->request('stock')->assertStatus(202)->assertJsonPath('data.type', 'stock');
        $id = $res->json('data.id');

        // The sync queue ran the job already; with a real worker the status would still be "pending" here.
        $show = $this->getJson("/api/v1/exports/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.rows', 1)
            ->assertJsonPath('data.downloadable', true)
            ->assertJsonPath('data.store.code', 'MAIN');
        $this->assertMatchesRegularExpression('/^stock-MAIN-\d{4}-\d{2}-\d{2}\.csv$/', $show->json('data.file_name'));

        $export = Export::findOrFail($id);
        Storage::disk('local')->assertExists("exports/{$this->company->id}/{$id}.csv");
        $rows = $this->csv($export);
        $this->assertSame(['sku', 'product', 'variant', 'quantity', 'low_stock_threshold', 'cost_price', 'value_at_cost'], $rows[0]);
        $this->assertSame(['COKE', 'Coke', 'Default', '100', '', '7000', '700000'], $rows[1]);

        // A short-lived signed link; opening it needs no bearer token.
        $link = $this->getJson("/api/v1/exports/{$id}/link")->assertOk();
        $this->app['auth']->forgetGuards();
        $download = $this->get($link->json('data.url'))->assertOk();
        $this->assertStringContainsString('text/csv', $download->headers->get('Content-Type'));
        $this->assertStringContainsString($show->json('data.file_name'), $download->headers->get('Content-Disposition'));
        $this->assertSame(Storage::disk('local')->size($export->file_path), strlen($download->streamedContent()));
    }

    public function test_the_orders_export_lists_every_order_in_the_period_with_safe_cells(): void
    {
        $evil = Customer::factory()->for($this->company)->create(['name' => '=HYPERLINK("http://evil","click")']);
        $a = $this->sell(2, $evil, 'card');
        $b = $this->sell(1);
        app(CancelOrder::class)->execute($b, $this->manager, '-1 refund');
        $old = $this->sell(1);
        Order::query()->whereKey($old->id)->update(['created_at' => now()->subDays(20)]);

        $export = Export::findOrFail($this->request('orders')->assertStatus(202)->json('data.id'));
        $rows = $this->csv($export);

        $this->assertSame(
            ['code', 'created_at', 'status', 'customer', 'cashier', 'items', 'gross_total', 'line_discount_total', 'order_discount', 'total', 'vat_total', 'paid_total', 'change_due', 'payment_methods', 'cancelled_at', 'cancel_reason'],
            $rows[0],
        );
        $this->assertCount(3, $rows); // header + 2 orders; the 20-day-old one is outside "today"
        $byCode = collect($rows)->slice(1)->keyBy(0);

        $this->assertSame('completed', $byCode[$a->code][2]);
        $this->assertSame("'=HYPERLINK(\"http://evil\",\"click\")", $byCode[$a->code][3]); // formula neutralised
        $this->assertSame('24000', $byCode[$a->code][9]);
        $this->assertSame('card', $byCode[$a->code][13]);
        $this->assertSame('cancelled', $byCode[$b->code][2]);
        $this->assertSame("'-1 refund", $byCode[$b->code][15]); // text starting with "-" neutralised too
        $this->assertSame('12000', $byCode[$b->code][9]);

        $this->assertSame(2, $export->rows);
    }

    public function test_the_period_filters_orders_and_purchase_orders(): void
    {
        $old = $this->sell(1);
        Order::query()->whereKey($old->id)->update(['created_at' => now()->subDays(20)]);
        $from = now(config('reports.timezone'))->subDays(21)->toDateString();
        $to = now(config('reports.timezone'))->subDays(19)->toDateString();

        $export = Export::findOrFail($this->request('orders', ['from' => $from, 'to' => $to])->json('data.id'));

        $rows = $this->csv($export);
        $this->assertCount(2, $rows);
        $this->assertSame($old->code, $rows[1][0]);
        $this->assertSame($from, $export->from_date?->toDateString());
        $this->assertMatchesRegularExpression("/^orders-MAIN-{$from}_{$to}\\.csv$/", (string) $export->file_name);

        $owner = $this->userWithRole(P::OWNER, $this->company, [$this->main]);
        $supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $po = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $owner, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 10, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($po, $owner);

        $poExport = Export::findOrFail($this->request('purchase_orders')->json('data.id'));
        $poRows = $this->csv($poExport);
        $this->assertSame(['code', 'created_at', 'supplier', 'status', 'expected_at', 'items', 'quantity_ordered', 'quantity_received', 'total'], $poRows[0]);
        $this->assertSame([$po->code, $poRows[1][1], 'Coca-Cola VN', 'ordered', '', '1', '10', '0', '70000'], $poRows[1]);
    }

    public function test_on_a_real_queue_the_request_returns_at_once_and_the_job_does_the_work(): void
    {
        Queue::fake();
        Notification::fake();

        $res = $this->request('stock')->assertStatus(202)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.downloadable', false);
        $id = $res->json('data.id');
        Queue::assertPushed(GenerateExport::class, fn (GenerateExport $job) => $job->exportId === $id && $job->queue === 'exports');
        Notification::assertNothingSent();

        app()->call([new GenerateExport($id), 'handle']);

        $this->assertSame(ExportStatus::Ready, Export::findOrFail($id)->status);
        Notification::assertSentTo($this->manager, ExportReadyNotification::class, fn (ExportReadyNotification $n) => $n->exportId === $id
            && $n->typeLabel === 'Stock' && $n->rows === 1 && $n->retentionDays === 7);

        // A duplicate/retried run leaves the finished export alone: no second file write, no second message.
        $before = Export::findOrFail($id)->completed_at;
        $this->travel(5)->minutes();
        app()->call([new GenerateExport($id), 'handle']);
        $this->assertEquals($before, Export::findOrFail($id)->completed_at);
        Notification::assertSentTimes(ExportReadyNotification::class, 1);
    }

    public function test_the_ready_notification_is_stored_for_the_requester(): void
    {
        $this->request('stock');

        Sanctum::actingAs($this->manager);
        $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.items.0.kind', 'export_ready')
            ->assertJsonPath('data.items.0.title', 'Stock export is ready');

        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
    }

    public function test_a_too_large_export_fails_cleanly_without_retries_or_a_file(): void
    {
        Notification::fake();
        config(['exports.max_rows' => 1]);
        $this->sell();
        $this->sell();

        $id = $this->request('orders')->assertStatus(202)->json('data.id');

        $export = Export::findOrFail($id);
        $this->assertSame(ExportStatus::Failed, $export->status);
        $this->assertSame('This export is too large. Choose a shorter period.', $export->error);
        $this->assertNull($export->file_path);
        Storage::disk('local')->assertMissing("exports/{$this->company->id}/{$id}.csv");
        Notification::assertNothingSent();
        $this->getJson("/api/v1/exports/{$id}/link")->assertStatus(409);
    }

    public function test_a_crashed_job_is_marked_failed_without_leaking_internals(): void
    {
        Queue::fake();
        $id = $this->request('stock')->json('data.id');

        (new GenerateExport($id))->failed(new RuntimeException('SQLSTATE[HY000]: disk /var/secret is full'));

        $export = Export::findOrFail($id);
        $this->assertSame(ExportStatus::Failed, $export->status);
        $this->assertSame('The export could not be created. Try again.', $export->error);

        // A finished export is never downgraded by a late failure callback.
        Queue::fake();
        $ok = $this->request('stock')->json('data.id');
        app()->call([new GenerateExport($ok), 'handle']);
        (new GenerateExport($ok))->failed(new RuntimeException('late'));
        $this->assertSame(ExportStatus::Ready, Export::findOrFail($ok)->status);
    }

    public function test_who_may_request_exports(): void
    {
        $this->request('stock', as: $this->cashier)->assertForbidden();

        Sanctum::actingAs($this->manager);
        $this->postJson($this->url($this->branch), ['type' => 'stock'])->assertForbidden(); // not assigned
        $this->postJson($this->url(Store::factory()->create()), ['type' => 'stock'])->assertNotFound(); // other company
        $this->postJson($this->url(), ['type' => 'payroll'])->assertJsonValidationErrors(['type']);
        $this->postJson($this->url(), [])->assertJsonValidationErrors(['type']);
        $this->postJson($this->url(), ['type' => 'orders', 'from' => '2026-10-08', 'to' => '2026-10-01'])->assertJsonValidationErrors(['to']);
        $this->postJson($this->url(), ['type' => 'orders', 'from' => '2020-01-01', 'to' => '2021-06-01'])
            ->assertJsonPath('errors.to.0', 'A report can cover at most 366 days.');
        $this->assertSame(0, Export::count());

        $this->postJson('/api/v1/exports')->assertStatus(405);
    }

    public function test_a_user_can_only_have_a_few_exports_in_progress(): void
    {
        Queue::fake(); // nothing runs, so each one stays pending

        for ($i = 0; $i < 3; $i++) {
            $this->request('stock')->assertStatus(202);
        }
        $this->request('stock')->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'You already have 3 exports in progress. Wait for one to finish.');

        // Another user is not affected.
        $this->request('stock', as: $this->userWithRole(P::OWNER, $this->company))->assertStatus(202);
    }

    public function test_exports_belong_to_their_requester(): void
    {
        $id = $this->request('stock')->json('data.id');
        $other = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/exports/{$id}")->assertNotFound();
        $this->getJson("/api/v1/exports/{$id}/link")->assertNotFound();
        $this->getJson('/api/v1/exports')->assertJsonPath('data.meta.total', 0);

        Sanctum::actingAs($this->manager);
        $this->getJson('/api/v1/exports')->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $id);
    }

    public function test_the_link_needs_a_ready_unexpired_export_and_current_access(): void
    {
        Queue::fake();
        $pending = $this->request('stock')->json('data.id');
        $this->getJson("/api/v1/exports/{$pending}/link")->assertStatus(409)->assertJsonPath('message', 'This export is not ready yet.');

        app()->call([new GenerateExport($pending), 'handle']);
        $this->getJson("/api/v1/exports/{$pending}/link")->assertOk();

        // Losing the reports permission also ends access to old files.
        $this->manager->roles()->sync([Role::where('name', P::CASHIER)->value('id')]);
        $this->manager->unsetRelation('roles');
        Sanctum::actingAs($this->manager->fresh());
        $this->getJson("/api/v1/exports/{$pending}/link")->assertForbidden();
    }

    public function test_download_links_are_signed_and_expire(): void
    {
        $id = $this->request('stock')->json('data.id');
        $url = $this->getJson("/api/v1/exports/{$id}/link")->json('data.url');
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertOk();
        $this->get(preg_replace('/signature=[^&]+/', 'signature=forged', $url))->assertForbidden();
        $this->get("/api/v1/exports/{$id}/download")->assertForbidden(); // no signature at all

        $this->travel(config('exports.link_minutes') + 1)->minutes();
        $this->get($url)->assertForbidden(); // the link itself expired

        $this->travelBack();
        Sanctum::actingAs($this->manager);
        $fresh = $this->getJson("/api/v1/exports/{$id}/link")->assertOk()->json('data.url');
        Export::query()->whereKey($id)->update(['expires_at' => now()->subMinute()]);
        $this->app['auth']->forgetGuards();
        $this->get($fresh)->assertNotFound(); // the file expired after the link was issued
    }

    public function test_pruning_removes_expired_exports_and_their_files(): void
    {
        $old = Export::findOrFail($this->request('stock')->json('data.id'));
        $this->travel(1)->second();
        $keep = Export::findOrFail($this->request('stock')->json('data.id'));
        $old->forceFill(['expires_at' => now()->subDay()])->save();

        $this->artisan('exports:prune')->expectsOutputToContain('Pruned 1 expired export')->assertExitCode(0);

        $this->assertNull(Export::find($old->id));
        Storage::disk('local')->assertMissing((string) $old->file_path);
        $this->assertNotNull(Export::find($keep->id));
        Storage::disk('local')->assertExists((string) $keep->file_path);
    }

    public function test_csv_cells_cannot_run_as_formulas(): void
    {
        foreach (['=1+1', '+1', '-1', '@SUM(A1)', "\tcmd", "\rcmd"] as $cell) {
            $this->assertSame("'".$cell, CsvWriter::safe($cell), json_encode($cell));
        }
        $this->assertSame('Coke', CsvWriter::safe('Coke'));
        $this->assertSame('0912345678', CsvWriter::safe('0912345678'));
        $this->assertSame(-5, CsvWriter::safe(-5)); // real numbers stay numbers
        $this->assertSame('', CsvWriter::safe(null));
        $this->assertSame('', CsvWriter::safe(''));
    }

    public function test_the_export_job_is_a_well_behaved_queue_job(): void
    {
        $job = new GenerateExport(5);

        $this->assertSame('exports', $job->queue);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120, 300], $job->backoff());
        $this->assertSame('5', $job->uniqueId());
        $this->assertTrue($job->afterCommit);
        $this->assertGreaterThan($job->timeout, config('queue.connections.redis.retry_after'));
    }
}
