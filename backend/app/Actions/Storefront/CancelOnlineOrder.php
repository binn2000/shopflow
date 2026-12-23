<?php

namespace App\Actions\Storefront;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\OnlineOrderStatus;
use App\Models\OnlineOrder;
use App\Models\User;
use App\Storefront\CustomerMail;
use App\Storefront\HoldJournal;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A web order that will not be sold; its held goods are free again. A transfer already received is paid back
 * by hand. Without a staff member it is the expiry of an unpaid order.
 */
class CancelOnlineOrder
{
    public function __construct(private readonly HoldJournal $journal) {}

    public function execute(OnlineOrder $order, ?User $staff, string $reason): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff, $reason) {
            $locked = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OnlineOrderStatus::Pending) {
                throw new ConflictHttpException('This order was already handled.');
            }
            if ($staff === null && $locked->holdsStock()) {
                throw new ConflictHttpException('This order has not expired.');
            }
            $locked->forceFill(['status' => OnlineOrderStatus::Cancelled, 'handled_by' => $staff?->id, 'handled_at' => now(), 'cancel_reason' => $reason])->save();
            // An expired order stopped holding its goods at its expiry time, not when this runs.
            $this->journal->released($locked, $staff === null ? 'expired' : 'cancelled', $staff, $staff === null ? $locked->expires_at : null);
            $who = $staff->name ?? 'Expiry';
            Audit::record(AuditEvent::OnlineOrderCancelled, "{$who} cancelled {$locked->code}", $locked, $staff, $locked->store_id, context: ['reason' => $reason, 'was_paid' => $locked->paid_at !== null]);
            CustomerMail::send($locked, 'cancelled');

            return $locked;
        });
    }
}
