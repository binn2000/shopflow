<?php

namespace App\Services;

use App\Enums\InventoryTransactionType;
use App\Events\LowStockReached;
use App\Events\StockChanged;
use App\Exceptions\InsufficientStockException;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Storefront\Reservations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The ONLY way to change stock (ADR-016). Every change writes an inventory_transactions row.
 *
 * - Runs in a DB transaction (joins the caller's transaction, e.g. checkout).
 * - Locks the affected inventory rows FOR UPDATE in ascending variant id order (deadlock-safe).
 * - Refuses to go below zero (ADR-017): throws InsufficientStockException listing every shortage,
 *   before anything is written. The single exception is `$allowNegative` (a sale rung up offline whose
 *   goods already left the shelf, ADR-035): the ledger then records the negative balance.
 * - A sale cannot take goods held for a waiting web order (the offline exception above still applies).
 * - Variants of products with track_inventory = false are skipped (no stock, no ledger row).
 */
class InventoryService
{
    /**
     * @param  list<StockLine>  $lines
     * @return list<InventoryTransaction>
     *
     * @throws InsufficientStockException
     */
    public function move(
        Store $store,
        InventoryTransactionType $type,
        array $lines,
        ?Model $reference = null,
        ?User $user = null,
        ?string $note = null,
        bool $allowNegative = false,
    ): array {
        $quantities = $this->mergeLines($lines);
        if ($quantities->isEmpty()) {
            return [];
        }

        return DB::transaction(function () use ($store, $type, $quantities, $reference, $user, $note, $allowNegative) {
            $variants = $this->trackedVariants($store, $quantities->keys()->all());
            if ($variants->isEmpty()) {
                return [];
            }
            $ids = $variants->keys()->sort()->values()->all();

            $rows = $this->lockRows($store, $ids);

            $direction = $type->direction();
            if ($direction < 0 && ! $allowNegative) {
                // Only selling respects web holds; counts, transfers and returns follow what is on the shelf.
                $held = $type === InventoryTransactionType::Sale ? app(Reservations::class)->held($store->id, $ids) : [];
                $this->assertAvailable($rows, $variants, $quantities, $held);
            }

            $transactions = [];
            $lowStock = [];
            foreach ($ids as $id) {
                $inventory = $rows[$id];
                $change = $direction * (int) $quantities[$id];
                $before = $inventory->quantity;
                $after = $before + $change;

                $inventory->forceFill(['quantity' => $after])->save();

                $threshold = $inventory->low_stock_threshold;
                if ($direction < 0 && $threshold !== null && $before > $threshold && $after <= $threshold) {
                    $lowStock[] = [$id, $after, $threshold];
                }

                $transaction = new InventoryTransaction;
                $transaction->forceFill([
                    'company_id' => $store->company_id,
                    'store_id' => $store->id,
                    'product_variant_id' => $id,
                    'type' => $type,
                    'quantity_change' => $change,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'reference_type' => $reference?->getMorphClass(),
                    'reference_id' => $reference?->getKey(),
                    'user_id' => $user?->id,
                    'note' => $note,
                ])->save();
                $transactions[] = $transaction;
            }

            // Seed data has no actor and does not need a live screen refresh.
            if ($user !== null) {
                StockChanged::forStore($store, $type->value, $ids);
            }

            // Held until the outermost transaction commits (ShouldDispatchAfterCommit).
            foreach ($lowStock as [$id, $quantity, $threshold]) {
                $variant = $variants[$id];
                LowStockReached::dispatch($store->id, $id, $variant->sku, self::label($variant), $quantity, $threshold);
            }

            return $transactions;
        });
    }

    /**
     * Current quantities of tracked variants, with their inventory rows locked FOR UPDATE.
     * Must be called inside a DB transaction (e.g. a stock count computes deltas from these values
     * and then calls move() in the same transaction, so no sale can slip in between).
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, int> variant id => quantity (untracked variants omitted)
     */
    public function lockedQuantities(Store $store, array $variantIds): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('lockedQuantities() must run inside a database transaction.');
        }

        $ids = $this->trackedVariants($store, array_values(array_unique($variantIds)))->keys()->sort()->values()->all();

        return $this->lockRows($store, $ids)->map(fn (Inventory $row) => $row->quantity);
    }

    /**
     * Current quantity (0 when the store never had the variant).
     */
    public function quantity(Store $store, ProductVariant $variant): int
    {
        return (int) Inventory::query()
            ->where('store_id', $store->id)
            ->where('product_variant_id', $variant->id)
            ->value('quantity');
    }

    /**
     * Ensure rows exist (quantity 0), then lock them in ascending variant id order (deadlock-safe).
     *
     * @param  list<int>  $ids  sorted ascending
     * @return Collection<int, Inventory> keyed by variant id
     */
    private function lockRows(Store $store, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        DB::table('inventories')->insertOrIgnore(array_map(fn (int $id) => [
            'company_id' => $store->company_id,
            'store_id' => $store->id,
            'product_variant_id' => $id,
            'quantity' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $ids));

        return Inventory::query()
            ->where('store_id', $store->id)
            ->whereIn('product_variant_id', $ids)
            ->orderBy('product_variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_variant_id');
    }

    /**
     * @param  list<StockLine>  $lines
     * @return Collection<int, int> variant id => total quantity
     */
    private function mergeLines(array $lines): Collection
    {
        return collect($lines)
            ->groupBy(fn (StockLine $line) => $line->variantId)
            ->map(fn (Collection $group) => (int) $group->sum(fn (StockLine $line) => $line->quantity));
    }

    /** "Product" or "Product · Variant" for messages. */
    private static function label(ProductVariant $variant): string
    {
        return $variant->name === ProductVariant::DEFAULT_NAME
            ? $variant->product->name
            : "{$variant->product->name} · {$variant->name}";
    }

    /**
     * @param  list<int>  $variantIds
     * @return Collection<int, ProductVariant> keyed by id
     */
    private function trackedVariants(Store $store, array $variantIds): Collection
    {
        $variants = ProductVariant::query()
            ->withTrashed()
            ->whereIn('id', $variantIds)
            ->with(['product' => fn ($q) => $q->withTrashed()])
            ->get()
            ->keyBy('id');

        foreach ($variantIds as $id) {
            $variant = $variants->get($id);
            if ($variant === null || $variant->company_id !== $store->company_id) {
                throw new InvalidArgumentException("Variant {$id} does not belong to the store's company.");
            }
        }

        return $variants->filter(fn (ProductVariant $v) => $v->product->track_inventory);
    }

    /**
     * @param  Collection<int, Inventory>  $rows
     * @param  Collection<int, ProductVariant>  $variants
     * @param  Collection<int, int>  $quantities
     * @param  array<int, int>  $held
     *
     * @throws InsufficientStockException
     */
    private function assertAvailable(Collection $rows, Collection $variants, Collection $quantities, array $held = []): void
    {
        $shortages = [];
        foreach ($rows as $id => $inventory) {
            $requested = (int) $quantities[$id];
            $available = max(0, $inventory->quantity - ($held[$id] ?? 0));
            if ($available < $requested) {
                $shortages[] = [
                    'product_variant_id' => (int) $id,
                    'sku' => $variants[$id]->sku,
                    'available' => $available,
                    'requested' => $requested,
                    'held' => $held[$id] ?? 0,
                ];
            }
        }

        if ($shortages !== []) {
            throw new InsufficientStockException($shortages);
        }
    }
}
