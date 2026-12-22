<?php

namespace App\Actions\Storefront;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\OnlineOrderStatus;
use App\Models\OnlineOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** A web order that will not be sold. Nothing to give back: stock and money have not moved yet. */
class CancelOnlineOrder
{
    public function execute(OnlineOrder $order, User $staff, string $reason): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff, $reason) {
            $locked = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OnlineOrderStatus::Pending) {
                throw new ConflictHttpException('This order was already handled.');
            }
            $locked->forceFill(['status' => OnlineOrderStatus::Cancelled, 'handled_by' => $staff->id, 'handled_at' => now(), 'cancel_reason' => $reason])->save();
            Audit::record(AuditEvent::OnlineOrderCancelled, "{$staff->name} cancelled {$locked->code}", $locked, $staff, $locked->store_id, context: ['reason' => $reason]);

            return $locked;
        });
    }
}
