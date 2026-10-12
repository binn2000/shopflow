<?php

namespace Tests\Feature\Api\V1\Reports;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Orders\CreateOrderReturn;
use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\InventoryTransactionType as T;
use App\Enums\PaymentMethod;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Pricing\Discount;
use App\Pricing\PriceCalculator;
use App\Pricing\PricingLine;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private ProductVariant $coke; // price 12,000 (VAT 10), cost 7,000

    private ProductVariant $milk; // price 25,000 (VAT 5), cost 15,000

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->coke = Product::factory()->for($this->company)->create(['sku' => 'COKE', 'price' => 12000, 'cost_price' => 7000, 'vat_rate' => 10])->defaultVariant;
        $this->milk = Product::factory()->for($this->company)->create(['sku' => 'MILK', 'price' => 25000, 'cost_price' => 15000, 'vat_rate' => 5])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($this->coke->id, 100), new StockLine($this->milk->id, 100)]);
        $this->cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $this->manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
    }

    /**
     * @param  list<array{0: ProductVariant, 1: int, 2?: array{type: string, value: int}|null}>  $lines
     */
    private function sell(array $lines): Order
    {
        $total = app(PriceCalculator::class)->calculate(array_map(fn (array $l) => new PricingLine(
            $l[0]->price, $l[1], $l[0]->product->vat_rate, Discount::fromArray($l[2] ?? null),
        ), $lines))->total;

        $items = array_map(fn (array $l) => array_filter([
            'product_variant_id' => $l[0]->id,
            'quantity' => $l[1],
            'discount' => $l[2] ?? null,
        ], fn ($v) => $v !== null), $lines);

        return app(Checkout::class)->execute($this->main, $this->cashier, (string) Str::uuid(), [
            'lines' => $items,
            'expected_total' => $total,
            'payments' => [['method' => 'cash', 'amount' => $total]],
        ])->order;
    }

    /** A: 2 coke + 1 milk · B: 1 coke with 10% off · C: 3 milk, cancelled · D: 1 coke, 10 days ago. */
    private function seedSales(): void
    {
        $this->sell([[$this->coke, 2], [$this->milk, 1]]);
        $this->sell([[$this->coke, 1, ['type' => 'percent', 'value' => 10]]]);
        $c = $this->sell([[$this->milk, 3]]);
        app(CancelOrder::class)->execute($c, $this->manager, 'Duplicate');
        $old = $this->sell([[$this->coke, 1]]);
        Order::query()->whereKey($old->id)->update(['created_at' => now()->subDays(10)]);
        // The line above bypasses the order events, so drop any dashboard cached by the sales before it.
        Cache::flush();
    }

    private function url(string $suffix, ?Store $store = null): string
    {
        return '/api/v1/stores/'.($store ?? $this->main)->id.$suffix;
    }

    private function today(): string
    {
        return now(config('reports.timezone'))->toDateString();
    }

    public function test_sales_summary_counts_completed_orders_and_separates_cancellations(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);

        $summary = $this->getJson($this->url('/reports/sales'))
            ->assertOk()
            ->assertJsonPath('data.period.days', 1)
            ->json('data.summary');

        // A: 24,000 + 25,000 = 49,000 · VAT 2,182 + 1,190 · cost 2×7,000 + 15,000 = 29,000
        // B: 10,800 after a 1,200 discount · VAT 982 · cost 7,000
        $this->assertSame(2, $summary['orders_count']);
        $this->assertSame(4, $summary['units_sold']);
        $this->assertSame(59800, $summary['revenue']);
        $this->assertSame(4354, $summary['vat']);
        $this->assertSame(55446, $summary['net_revenue']);
        $this->assertSame(1200, $summary['discounts']);
        $this->assertSame(29900, $summary['average_order_value']);
        $this->assertSame(36000, $summary['cost']);
        $this->assertSame(19446, $summary['gross_profit']);
        $this->assertSame(0, $summary['cost_missing_lines']);
        $this->assertSame(1, $summary['cancelled_count']);
        $this->assertSame(75000, $summary['cancelled_amount']); // not in revenue
    }

    public function test_returns_are_reported_separately_and_adjust_the_after_returns_figures(): void
    {
        $this->seedSales();
        $a = Order::query()->where('total', 49000)->firstOrFail();
        $cokeLine = $a->items()->where('product_variant_id', $this->coke->id)->firstOrFail();
        app(CreateOrderReturn::class)->execute($a, $this->manager, [['order_item_id' => $cokeLine->id, 'quantity' => 1]], 'Wrong flavour', PaymentMethod::Cash);
        Cache::flush();
        Sanctum::actingAs($this->manager);

        $summary = $this->getJson($this->url('/reports/sales'))->assertOk()->json('data.summary');

        // What the till took is unchanged; the return is its own line (12,000 refunded, VAT 1,091, cost 7,000 back on the shelf).
        $this->assertSame(59800, $summary['revenue']);
        $this->assertSame(19446, $summary['gross_profit']);
        $this->assertSame(1, $summary['returns_count']);
        $this->assertSame(12000, $summary['returns_amount']);
        $this->assertSame(1091, $summary['returns_vat']);
        $this->assertSame(7000, $summary['returned_cost']);
        $this->assertSame(47800, $summary['revenue_after_returns']);
        $this->assertSame(15537, $summary['gross_profit_after_returns']); // 19,446 − (12,000 − 1,091) + 7,000
    }

    public function test_period_is_inclusive_and_excludes_days_outside_it(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);
        $tenDaysAgo = now(config('reports.timezone'))->subDays(10)->toDateString();

        // Only the sale of 10 days ago: 1 coke.
        $this->getJson($this->url("/reports/sales?from={$tenDaysAgo}&to={$tenDaysAgo}"))
            ->assertOk()
            ->assertJsonPath('data.summary.orders_count', 1)
            ->assertJsonPath('data.summary.revenue', 12000)
            ->assertJsonCount(1, 'data.by_day');

        // Open-ended period: to defaults to today; the cancelled order is not counted.
        $this->getJson($this->url("/reports/sales?from={$tenDaysAgo}"))
            ->assertJsonPath('data.summary.orders_count', 3)
            ->assertJsonPath('data.summary.revenue', 12000 + 59800);

        $this->getJson($this->url("/reports/sales?from={$tenDaysAgo}&to=2000-01-01"))
            ->assertUnprocessable()->assertJsonValidationErrors(['to']);
        $this->getJson($this->url('/reports/sales?from=2020-01-01&to=2021-06-01'))
            ->assertUnprocessable()->assertJsonPath('errors.to.0', 'A report can cover at most 366 days.');
        $this->getJson($this->url('/reports/sales?from=08/10/2026'))->assertJsonValidationErrors(['from']);
    }

    public function test_by_day_is_zero_filled_and_breakdowns_add_up(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);
        $from = now(config('reports.timezone'))->subDays(6)->toDateString();

        $data = $this->getJson($this->url("/reports/sales?from={$from}&to={$this->today()}"))->assertOk()->json('data');

        $this->assertCount(7, $data['by_day']);
        $this->assertSame(0, $data['by_day'][0]['orders_count']); // the sale 10 days ago is outside the 7 days
        $this->assertSame($this->today(), $data['by_day'][6]['date']);
        $this->assertSame(59800, $data['by_day'][6]['revenue']);
        $this->assertSame(55446, $data['by_day'][6]['net_revenue']);
        $this->assertSame(59800, array_sum(array_column($data['by_day'], 'revenue')));

        $this->assertSame(59800, array_sum(array_column($data['by_cashier'], 'revenue')));
        $this->assertSame($this->cashier->id, $data['by_cashier'][0]['cashier']['id']);
        $this->assertSame(59800, collect($data['payments'])->firstWhere('method', 'cash')['amount']);

        // Best sellers by revenue: coke 34,800 (A + B), milk 25,000 (A; the cancelled order is excluded).
        $this->assertSame(['COKE', 'MILK'], array_column($data['top_products'], 'sku'));
        $this->assertSame(3, $data['top_products'][0]['quantity']);
    }

    public function test_top_products_and_profit_per_product(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);

        $top = $this->getJson($this->url('/reports/sales'))->assertOk()->json('data.top_products');
        $coke = collect($top)->firstWhere('sku', 'COKE');
        $milk = collect($top)->firstWhere('sku', 'MILK');

        // COKE: A 2 × 12,000 + B 10,800 (after 10%) = 34,800 · VAT 2,182 + 982 = 3,164 · cost 3 × 7,000
        $this->assertSame(3, $coke['quantity']);
        $this->assertSame(34800, $coke['revenue']);
        $this->assertSame(34800 - 3164 - 21000, $coke['gross_profit']); // 10,636
        // MILK: A 1 × 25,000 · VAT 1,190 · cost 15,000
        $this->assertSame(1, $milk['quantity']);
        $this->assertSame(25000, $milk['revenue']);
        $this->assertSame(25000 - 1190 - 15000, $milk['gross_profit']); // 8,810

        // Per-product profits add up to the summary's gross profit.
        $this->assertSame(19446, $coke['gross_profit'] + $milk['gross_profit']);
    }

    public function test_lines_sold_without_a_cost_are_flagged(): void
    {
        $noCost = Product::factory()->for($this->company)->create(['sku' => 'NOCOST', 'price' => 5000, 'cost_price' => null, 'vat_rate' => 10])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($noCost->id, 5)]);
        $this->sell([[$noCost, 2]]);
        Sanctum::actingAs($this->manager);

        $summary = $this->getJson($this->url('/reports/sales'))->assertOk()->json('data.summary');

        $this->assertSame(1, $summary['cost_missing_lines']);
        $this->assertSame(10000, $summary['revenue']);
        $this->assertSame(10000 - 909, $summary['gross_profit']); // counted at cost 0, so flagged above
    }

    public function test_purchase_report_counts_receipts_and_outstanding_orders(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company, [$this->main]);
        $supplier = Supplier::factory()->for($this->company)->create(['name' => 'Coca-Cola VN']);
        $po = app(CreatePurchaseOrder::class)->execute($this->main, $supplier, $owner, [
            'items' => [['product_variant_id' => $this->coke->id, 'quantity' => 10, 'unit_cost' => 7000]],
        ]);
        app(ChangePurchaseOrderStatus::class)->place($po, $owner);
        app(ReceivePurchaseOrder::class)->execute($po, $owner, [['product_variant_id' => $this->coke->id, 'quantity' => 4]]);

        Sanctum::actingAs($this->manager);
        $data = $this->getJson($this->url('/reports/purchases'))->assertOk()->json('data');

        $this->assertSame(1, $data['summary']['receipts_count']);
        $this->assertSame(28000, $data['summary']['received_total']);
        $this->assertSame(1, $data['summary']['open_orders_count']);
        $this->assertSame(42000, $data['summary']['outstanding_amount']); // (10 − 4) × 7,000
        $this->assertSame('Coca-Cola VN', $data['by_supplier'][0]['supplier']['name']);
        $this->assertSame(28000, $data['by_supplier'][0]['total']);
    }

    public function test_stock_report_values_stock_at_cost_and_lists_low_stock(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);
        $milkQty = app(InventoryService::class)->quantity($this->main, $this->milk); // 100 − 1 sold (3 cancelled back)
        $cokeQty = app(InventoryService::class)->quantity($this->main, $this->coke); // 100 − 2 − 1 − 1
        $this->assertSame(99, $milkQty);
        $this->assertSame(96, $cokeQty);

        DB::table('inventories')->where('product_variant_id', $this->milk->id)->update(['low_stock_threshold' => 100]);

        $data = $this->getJson($this->url('/reports/stock'))->assertOk()->json('data');
        $this->assertSame(2, $data['summary']['variants_count']);
        $this->assertSame($milkQty + $cokeQty, $data['summary']['units']);
        $this->assertSame($cokeQty * 7000 + $milkQty * 15000, $data['summary']['value_at_cost']);
        $this->assertSame(1, $data['summary']['low_stock_count']);
        $this->assertSame(0, $data['summary']['out_of_stock_count']);
        $this->assertSame('MILK', $data['low_stock'][0]['sku']);
        $this->assertSame(100, $data['low_stock'][0]['low_stock_threshold']);
    }

    public function test_dashboard_shows_today_last_days_and_attention_items(): void
    {
        $this->seedSales();
        Sanctum::actingAs($this->manager);

        $data = $this->getJson($this->url('/dashboard'))->assertOk()->json('data');

        $this->assertSame($this->today(), $data['date']);
        $this->assertSame(2, $data['today']['orders_count']);
        $this->assertSame(59800, $data['today']['revenue']);
        $this->assertCount(7, $data['last_7_days']);
        $this->assertSame(59800, array_sum(array_column($data['last_7_days'], 'revenue')));
        $this->assertSame('COKE', $data['top_products_today'][0]['sku']);
        $this->assertArrayHasKey('value_at_cost', $data['stock']);
        $this->assertSame(0, $data['open_purchase_orders']);
    }

    public function test_reports_are_for_managers_and_owners_in_an_assigned_store_only(): void
    {
        $this->seedSales();

        foreach ([P::CASHIER, P::WAREHOUSE] as $role) {
            Sanctum::actingAs($this->userWithRole($role, $this->company, [$this->main]));
            $this->getJson($this->url('/dashboard'))->assertForbidden();
            $this->getJson($this->url('/reports/sales'))->assertForbidden();
            $this->getJson($this->url('/reports/stock'))->assertForbidden();
        }

        Sanctum::actingAs($this->userWithRole(P::MANAGER, $this->company, [$this->main]));
        $this->getJson($this->url('/reports/purchases', $this->branch))->assertForbidden(); // not assigned
        $this->getJson($this->url('/reports/sales', Store::factory()->create()))->assertNotFound(); // other company

        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));
        $this->getJson($this->url('/dashboard', $this->branch))->assertOk();
    }
}
