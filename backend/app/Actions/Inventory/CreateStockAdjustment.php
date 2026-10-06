<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\InsufficientStockException;
use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates AND applies a stock adjustment in one transaction (TASK-011).
 *
 * Each item is either a delta (`quantity_change`, ±) or a stock count (`counted_quantity`).
 * Counts are turned into deltas only after the inventory rows are locked, so a concurrent
 * sale cannot be lost. Lines that end up with no change are dropped; if nothing changes → 422.
 * A decrease below zero → InsufficientStockException (409) and the whole adjustment is rolled back.
 */
class CreateStockAdjustment
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_variant_id: int, quantity_change?: int|null, counted_quantity?: int|null}>  $items
     *
     * @throws ValidationException|InsufficientStockException
     */
    public function execute(Store $store, User $user, StockAdjustmentReason $reason, ?string $note, array $items): StockAdjustment
    {
        $variantIds = array_map(fn (array $i) => (int) $i['product_variant_id'], $items);
        $this->assertSellableTrackedVariants($store, $variantIds);

        return DB::transaction(function () use ($store, $user, $reason, $note, $items) {
            $current = $this->inventory->lockedQuantities($store, array_map(fn (array $i) => (int) $i['product_variant_id'], $items));

            $deltas = [];
            $counted = [];
            foreach ($items as $item) {
                $id = (int) $item['product_variant_id'];
                if (isset($item['counted_quantity'])) {
                    $counted[$id] = (int) $item['counted_quantity'];
                    $deltas[$id] = $counted[$id] - (int) $current[$id];
                } else {
                    $deltas[$id] = (int) $item['quantity_change'];
                }
            }
            $deltas = array_filter($deltas, fn (int $d) => $d !== 0);

            if ($deltas === []) {
                throw ValidationException::withMessages([
                    'items' => 'Nothing to adjust: every counted quantity already matches the stock.',
                ]);
            }

            $adjustment = new StockAdjustment;
            $adjustment->forceFill([
                'company_id' => $store->company_id,
                'store_id' => $store->id,
                'reason' => $reason,
                'note' => $note,
                'user_id' => $user->id,
            ])->save();
            $adjustment->forceFill(['code' => 'ADJ-'.str_pad((string) $adjustment->id, 6, '0', STR_PAD_LEFT)])->save();

            $in = $out = [];
            foreach ($deltas as $id => $delta) {
                $delta > 0 ? $in[] = new StockLine($id, $delta) : $out[] = new StockLine($id, -$delta);
            }
            // Decreases first: if stock is short nothing at all is written.
            $transactions = [
                ...$this->inventory->move($store, InventoryTransactionType::AdjustmentOut, $out, $adjustment, $user, $note),
                ...$this->inventory->move($store, InventoryTransactionType::AdjustmentIn, $in, $adjustment, $user, $note),
            ];

            foreach ($transactions as $tx) {
                /** @var InventoryTransaction $tx */
                $adjustment->items()->forceCreate([
                    'product_variant_id' => $tx->product_variant_id,
                    'counted_quantity' => $counted[$tx->product_variant_id] ?? null,
                    'quantity_change' => $tx->quantity_change,
                    'quantity_before' => $tx->quantity_before,
                    'quantity_after' => $tx->quantity_after,
                ]);
            }

            return $adjustment;
        });
    }

    /**
     * Variants must belong to the store's company, not be deleted, and be stock-tracked.
     *
     * @param  list<int>  $variantIds
     *
     * @throws ValidationException
     */
    private function assertSellableTrackedVariants(Store $store, array $variantIds): void
    {
        $valid = ProductVariant::query()
            ->whereIn('id', $variantIds)
            ->where('company_id', $store->company_id)
            ->whereHas('product', fn ($q) => $q->where('track_inventory', true))
            ->pluck('id')
            ->all();

        $errors = [];
        foreach ($variantIds as $index => $id) {
            if (! in_array($id, $valid, true)) {
                $errors["items.{$index}.product_variant_id"] = 'This variant does not exist or its stock is not tracked.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
