<?php

namespace App\Listeners;

use App\Enums\PurchaseOrderStatus;
use App\Events\GoodsReceived;
use App\Models\User;
use App\Notifications\GoodsReceivedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells whoever created the purchase order (unless they received it themselves). */
class SendGoodsReceivedNotifications implements ShouldQueue
{
    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(GoodsReceived $event): void
    {
        $receipt = $event->receipt->loadMissing(['purchaseOrder', 'store', 'receiver']);
        $order = $receipt->purchaseOrder;
        if ($order->status === PurchaseOrderStatus::Received
            || $order->created_by === null
            || $order->created_by === $receipt->received_by) {
            return;
        }

        User::query()->find($order->created_by)?->notify(new GoodsReceivedNotification(
            $receipt->store_id, $receipt->store->name, $order->id, (string) $order->code, (string) $receipt->code,
            $order->status->value, $receipt->receiver->name ?? 'Someone',
        ));
    }

    public function failed(GoodsReceived $event, Throwable $e): void
    {
        Log::warning('Goods-received notification failed', ['receipt_id' => $event->receipt->id, 'error' => $e->getMessage()]);
    }
}
