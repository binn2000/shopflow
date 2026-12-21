<?php

namespace App\Actions\Cash;

use App\Audit\Audit;
use App\Cash\ShiftSummary;
use App\Enums\AuditEvent;
use App\Enums\CashMovementType;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Cash put into or taken out of an open drawer (ADR-031); a pay out cannot exceed what the drawer should hold. */
class RecordCashMovement
{
    /**
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(CashShift $shift, User $user, CashMovementType $type, int $amount, string $reason): CashMovement
    {
        return DB::transaction(function () use ($shift, $user, $type, $amount, $reason) {
            /** @var CashShift $locked */
            $locked = CashShift::query()->lockForUpdate()->findOrFail($shift->id);
            if (! $locked->isOpen()) {
                throw new ConflictHttpException('This shift is closed.');
            }

            if ($type === CashMovementType::PayOut) {
                $expected = ShiftSummary::for($locked)['expected_cash'];
                if ($amount > $expected) {
                    throw ValidationException::withMessages(['amount' => __('The drawer should hold :amount; you cannot take out more.', ['amount' => Money::format(max(0, $expected))])]);
                }
            }

            $movement = new CashMovement;
            $movement->forceFill([
                'company_id' => $locked->company_id,
                'store_id' => $locked->store_id,
                'cash_shift_id' => $locked->id,
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
                'created_by' => $user->id,
            ])->save();

            Audit::record(
                AuditEvent::CashMovementRecorded,
                ($type === CashMovementType::PayIn ? 'Paid in ' : 'Paid out ')."{$amount} VND ({$locked->code}): {$reason}",
                $locked,
                $user,
                $locked->store_id,
                context: ['type' => $type->value, 'amount' => $amount, 'reason' => $reason],
            );

            return $movement;
        });
    }
}
