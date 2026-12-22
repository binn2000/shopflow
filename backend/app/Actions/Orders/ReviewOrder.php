<?php

namespace App\Actions\Orders;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** A manager has checked a flagged offline sale (ADR-035). The order itself does not change; its flags stay. */
class ReviewOrder
{
    public function execute(Order $order, User $reviewer, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $reviewer, $note) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->needs_review) {
                throw new ConflictHttpException('This order is not waiting for review.');
            }
            $locked->forceFill(['needs_review' => false, 'reviewed_at' => now(), 'reviewed_by' => $reviewer->id, 'review_note' => $note])->save();
            Audit::record(AuditEvent::OrderReviewed, "{$reviewer->name} reviewed {$locked->code}", $locked, $reviewer, $locked->store_id, context: ['flags' => $locked->review_flags, 'note' => $note]);

            return $locked;
        });
    }
}
