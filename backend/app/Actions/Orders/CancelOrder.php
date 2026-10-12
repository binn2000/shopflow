<?php

namespace App\Actions\Orders;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cancels a whole completed order (ADR-020): every item goes back to stock (sale_return ledger rows)
 * and every payment is marked refunded (the money itself is returned at the till / bank).
 * The order row is locked so two cancels cannot both return the stock. An order with returns is not
 * cancelled any more (ADR-027): the remaining items are returned instead, so no stock or money moves twice.
 */
class CancelOrder
{
    public function __construct(private readonly InventoryService $inventory) {}

    /** @throws ConflictHttpException */
    public function execute(Order $order, User $user, string $reason): Order
    {
        return DB::transaction(function () use ($order, $user, $reason) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OrderStatus::Completed) {
                throw new ConflictHttpException('Only completed orders can be cancelled.');
            }
            if ($locked->returns()->exists()) {
                throw new ConflictHttpException('This order already has returns; return the remaining items instead of cancelling it.');
            }

            $this->inventory->move(
                $locked->store,
                InventoryTransactionType::SaleReturn,
                $locked->items->map(fn (OrderItem $i) => new StockLine($i->product_variant_id, $i->quantity))->all(),
                $locked,
                $user,
                $reason,
            );

            $locked->payments()->update(['status' => PaymentStatus::Refunded, 'refunded_at' => now()]);
            $locked->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            Audit::record(
                AuditEvent::OrderCancelled,
                "Cancelled order {$locked->code} ({$locked->total} VND) at {$locked->store->name}",
                $locked,
                $user,
                $locked->store_id,
                old: ['status' => OrderStatus::Completed->value],
                new: ['status' => OrderStatus::Cancelled->value],
                context: ['reason' => $reason, 'total' => $locked->total],
            );

            OrderCancelled::dispatch($locked);

            return $locked;
        });
    }
}
