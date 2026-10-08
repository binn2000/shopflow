<?php

namespace App\Listeners;

use App\Events\LowStockReached;
use App\Models\Store;
use App\Notifications\LowStockNotification;
use App\Notifications\Recipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Warns the people who can restock (inventory.adjust: Warehouse, Manager, Owner) of that store. */
class SendLowStockNotifications implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(LowStockReached $event): void
    {
        $store = Store::query()->find($event->storeId);
        if ($store === null) {
            return;
        }

        Notification::send(
            Recipients::forStore($store, 'inventory.adjust'),
            new LowStockNotification($store->id, $store->name, $event->variantId, $event->sku, $event->label, $event->quantity, $event->threshold),
        );
    }

    public function failed(LowStockReached $event, Throwable $e): void
    {
        Log::warning('Low-stock notification failed', ['store_id' => $event->storeId, 'variant_id' => $event->variantId, 'error' => $e->getMessage()]);
    }
}
