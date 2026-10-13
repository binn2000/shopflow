<?php

namespace App\Events;

use App\Models\Store;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Stock of some variants of a store moved (sale, return, receipt, transfer, adjustment, …). Dispatched by
 * InventoryService after the movement commits, so screens refresh with the stored numbers (ADR-028).
 * Carries ids only: clients reload the quantities through the API.
 */
class StockChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param  list<int>  $variantIds */
    public function __construct(
        public readonly int $storeId,
        public readonly string $type,
        public readonly array $variantIds,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("stock.{$this->storeId}")];
    }

    public function broadcastAs(): string
    {
        return 'stock.changed';
    }

    /** @return array<string, int|string|list<int>> */
    public function broadcastWith(): array
    {
        return [
            'store_id' => $this->storeId,
            'type' => $this->type,
            'variant_ids' => $this->variantIds,
        ];
    }

    public static function forStore(Store $store, string $type, array $variantIds): void
    {
        self::dispatch($store->id, $type, array_values($variantIds));
    }
}
