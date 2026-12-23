<?php

namespace Tests\Feature\Inventory;

use App\Enums\InventoryTransactionType as T;
use App\Exceptions\InsufficientStockException;
use App\Models\Company;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private InventoryService $service;

    private Store $store;

    private ProductVariant $coke;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(InventoryService::class);
        $company = Company::factory()->create();
        $this->store = Store::factory()->for($company)->create();
        $this->coke = Product::factory()->for($company)->create(['sku' => 'COKE'])->defaultVariant;
        $this->milk = Product::factory()->for($company)->create(['sku' => 'MILK'])->defaultVariant;
    }

    private function qty(ProductVariant $v, ?Store $store = null): int
    {
        return $this->service->quantity($store ?? $this->store, $v);
    }

    public function test_increase_creates_row_and_ledger_entry(): void
    {
        $user = User::factory()->create();
        [$tx] = $this->service->move($this->store, T::AdjustmentIn, [new StockLine($this->coke->id, 10)], $user, $user, 'opening');

        $this->assertSame(10, $this->qty($this->coke));
        $this->assertSame(10, $tx->quantity_change);
        $this->assertSame(0, $tx->quantity_before);
        $this->assertSame(10, $tx->quantity_after);
        $this->assertSame(T::AdjustmentIn, $tx->fresh()->type);
        $this->assertSame($user->id, $tx->user_id);
        $this->assertSame('opening', $tx->note);
        $this->assertSame([$user->getMorphClass(), $user->id], [$tx->reference_type, $tx->reference_id]);
    }

    public function test_decrease_reduces_stock_with_negative_change(): void
    {
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 10)]);
        [$tx] = $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 3)]);

        $this->assertSame(7, $this->qty($this->coke));
        $this->assertSame([-3, 10, 7], [$tx->quantity_change, $tx->quantity_before, $tx->quantity_after]);
    }

    public function test_selling_exactly_all_stock_is_allowed(): void
    {
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 2)]);
        $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 2)]);

        $this->assertSame(0, $this->qty($this->coke));
    }

    public function test_cannot_go_below_zero_and_nothing_is_written(): void
    {
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 5), new StockLine($this->milk->id, 1)]);
        $ledgerBefore = InventoryTransaction::count();

        try {
            $this->service->move($this->store, T::Sale, [
                new StockLine($this->coke->id, 2), // ok on its own
                new StockLine($this->milk->id, 3), // short by 2
            ]);
            $this->fail('Expected InsufficientStockException');
        } catch (InsufficientStockException $e) {
            $this->assertSame([[
                'product_variant_id' => $this->milk->id, 'sku' => 'MILK', 'available' => 1, 'requested' => 3,
                'held' => 0,
            ]], $e->shortages);
        }

        // All-or-nothing: coke was not decreased either.
        $this->assertSame(5, $this->qty($this->coke));
        $this->assertSame(1, $this->qty($this->milk));
        $this->assertSame($ledgerBefore, InventoryTransaction::count());
    }

    public function test_never_stocked_variant_has_zero_available(): void
    {
        $this->expectException(InsufficientStockException::class);

        $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 1)]);
    }

    public function test_duplicate_lines_are_merged_before_checking(): void
    {
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 3)]);

        try {
            $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 2), new StockLine($this->coke->id, 2)]);
            $this->fail('Expected InsufficientStockException');
        } catch (InsufficientStockException $e) {
            $this->assertSame(4, $e->shortages[0]['requested']);
        }

        $txs = $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 1), new StockLine($this->coke->id, 2)]);
        $this->assertCount(1, $txs);
        $this->assertSame(-3, $txs[0]->quantity_change);
        $this->assertSame(0, $this->qty($this->coke));
    }

    public function test_stock_is_per_store(): void
    {
        $other = Store::factory()->for($this->store->company)->create();
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 4)]);

        $this->assertSame(0, $this->qty($this->coke, $other));
        $this->expectException(InsufficientStockException::class);
        $this->service->move($other, T::Sale, [new StockLine($this->coke->id, 1)]);
    }

    public function test_untracked_products_are_skipped(): void
    {
        $bag = Product::factory()->for($this->store->company)->create(['track_inventory' => false])->defaultVariant;

        $txs = $this->service->move($this->store, T::Sale, [new StockLine($bag->id, 100)]);

        $this->assertSame([], $txs);
        $this->assertDatabaseMissing('inventories', ['product_variant_id' => $bag->id]);
    }

    public function test_variant_of_another_company_is_rejected(): void
    {
        $foreign = Product::factory()->create()->defaultVariant;

        $this->expectException(InvalidArgumentException::class);
        $this->service->move($this->store, T::Purchase, [new StockLine($foreign->id, 1)]);
    }

    public function test_quantity_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StockLine($this->coke->id, 0);
    }

    public function test_joins_the_callers_transaction_and_rolls_back_with_it(): void
    {
        try {
            DB::transaction(function () {
                $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 9)]);
                throw new RuntimeException('checkout failed later');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $this->qty($this->coke));
        $this->assertSame(0, InventoryTransaction::count());
    }

    public function test_ledger_rows_are_immutable(): void
    {
        [$tx] = $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 1)]);

        $this->expectException(LogicException::class);
        $tx->forceFill(['note' => 'edited'])->save();
    }

    public function test_ledger_rows_cannot_be_deleted(): void
    {
        [$tx] = $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 1)]);

        $this->expectException(LogicException::class);
        $tx->delete();
    }

    public function test_stock_goes_below_zero_only_when_explicitly_allowed(): void
    {
        $this->service->move($this->store, T::Purchase, [new StockLine($this->coke->id, 1)]);

        try {
            $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 3)]);
            $this->fail('A normal sale must not take stock below zero.');
        } catch (InsufficientStockException) {
            $this->assertSame(1, $this->service->quantity($this->store, $this->coke));
        }

        // ADR-035: an offline sale whose goods already left the shelf is recorded, with the negative balance in the ledger.
        [$tx] = $this->service->move($this->store, T::Sale, [new StockLine($this->coke->id, 3)], allowNegative: true);
        $this->assertSame(-2, $this->service->quantity($this->store, $this->coke));
        $this->assertSame([1, -2], [$tx->quantity_before, $tx->quantity_after]);
    }

    public function test_insufficient_stock_renders_as_409_envelope_for_api(): void
    {
        $e = new InsufficientStockException([['product_variant_id' => 1, 'sku' => 'A', 'available' => 0, 'requested' => 2]]);

        $response = $e->render(Request::create('/api/v1/anything'));

        $this->assertSame(409, $response?->getStatusCode());
        $this->assertSame([
            'success' => false,
            'message' => 'Insufficient stock.',
            'errors' => ['stock' => [['product_variant_id' => 1, 'sku' => 'A', 'available' => 0, 'requested' => 2]]],
        ], $response->getData(true));
    }
}
