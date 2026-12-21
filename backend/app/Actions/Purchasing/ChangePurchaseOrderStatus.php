<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\PurchaseOrderStatus;
use App\Events\ManagementActivity;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Status changes that do not move stock (ADR-021), each on the locked order row:
 * - place:  draft → ordered (lines are locked from now on)
 * - cancel: draft | ordered → cancelled, only while nothing has been received
 * - close:  partially_received → closed (the rest is no longer expected)
 */
class ChangePurchaseOrderStatus
{
    /** @throws ConflictHttpException */
    public function place(PurchaseOrder $order, User $user): PurchaseOrder
    {
        return $this->transition($order, [PurchaseOrderStatus::Draft], 'Only draft purchase orders can be placed.', fn (PurchaseOrder $o) => $o->forceFill([
            'status' => PurchaseOrderStatus::Ordered,
            'ordered_by' => $user->id,
            'ordered_at' => now(),
        ]), $user, AuditEvent::PurchaseOrderPlaced, 'Placed');
    }

    /** @throws ConflictHttpException */
    public function cancel(PurchaseOrder $order, User $user, string $reason): PurchaseOrder
    {
        return $this->transition($order, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered], 'Only purchase orders with nothing received can be cancelled; close it instead.', fn (PurchaseOrder $o) => $o->forceFill([
            'status' => PurchaseOrderStatus::Cancelled,
            'cancelled_by' => $user->id,
            'cancelled_at' => now(),
            'status_reason' => $reason,
        ]), $user, AuditEvent::PurchaseOrderCancelled, 'Cancelled', $reason);
    }

    /** @throws ConflictHttpException */
    public function close(PurchaseOrder $order, User $user, string $reason): PurchaseOrder
    {
        return $this->transition($order, [PurchaseOrderStatus::PartiallyReceived], 'Only partially received purchase orders can be closed.', fn (PurchaseOrder $o) => $o->forceFill([
            'status' => PurchaseOrderStatus::Closed,
            'closed_by' => $user->id,
            'closed_at' => now(),
            'status_reason' => $reason,
        ]), $user, AuditEvent::PurchaseOrderClosed, 'Closed', $reason);
    }

    /**
     * @param  list<PurchaseOrderStatus>  $from
     * @param  callable(PurchaseOrder): PurchaseOrder  $apply
     */
    private function transition(PurchaseOrder $order, array $from, string $error, callable $apply, User $user, AuditEvent $event, string $verb, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $from, $error, $apply, $user, $event, $verb, $reason) {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($locked->status, $from, true)) {
                throw new ConflictHttpException($error);
            }
            $previous = $locked->status->value;
            $apply($locked)->save();

            Audit::record(
                $event,
                "{$verb} purchase order {$locked->code} ({$locked->total} VND)",
                $locked,
                $user,
                $locked->store_id,
                old: ['status' => $previous],
                new: ['status' => $locked->status->value],
                context: ['reason' => $reason, 'total' => $locked->total],
            );

            if ($event === AuditEvent::PurchaseOrderPlaced) {
                ManagementActivity::dispatch(
                    $locked->company_id,
                    $locked->store_id,
                    'purchase_order_placed',
                    'Purchase order :code placed',
                    ':supplier: :total VND at :store.',
                    ['store_id' => $locked->store_id, 'purchase_order_id' => $locked->id],
                    ['code' => $locked->code, 'supplier' => $locked->supplier->name, 'total' => $locked->total, 'store' => $locked->store->name],
                );
            }

            return $locked;
        });
    }
}
