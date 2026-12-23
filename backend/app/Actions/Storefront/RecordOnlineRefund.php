<?php

namespace App\Actions\Storefront;

use App\Actions\Cash\RecordCashMovement;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\CashShift;
use App\Models\OnlineOrder;
use App\Models\User;
use App\Storefront\CustomerMail;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Staff paid back a cancelled order that had been paid. Cash comes out of the open drawer. */
class RecordOnlineRefund
{
    public function __construct(private readonly RecordCashMovement $movements) {}

    public function execute(OnlineOrder $order, User $staff, PaymentMethod $method, string $note): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff, $method, $note) {
            $locked = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->refundDue()) {
                throw new ConflictHttpException('This order has no refund due.');
            }
            if ($method === PaymentMethod::Cash) {
                $shift = CashShift::query()->where('open_store_id', $locked->store_id)->first()
                    ?? throw new ConflictHttpException('Open the cash drawer before refunding in cash.');
                $this->movements->execute($shift, $staff, CashMovementType::PayOut, $locked->amountDue(), "Refund {$locked->code}");
            }
            $locked->forceFill(['refunded_at' => now(), 'refunded_by' => $staff->id, 'refund_method' => $method->value, 'refund_note' => $note])->save();
            Audit::record(AuditEvent::OnlineOrderRefunded, "{$staff->name} refunded {$locked->code}", $locked, $staff, $locked->store_id, context: ['method' => $method->value, 'amount' => $locked->amountDue(), 'note' => $note]);
            CustomerMail::send($locked, 'refunded');

            return $locked;
        });
    }
}
