<?php

namespace App\Actions\Cash;

use App\Audit\Audit;
use App\Cash\ShiftSummary;
use App\Enums\AuditEvent;
use App\Events\ManagementActivity;
use App\Models\CashShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Closes the shift with the cash that was counted (ADR-031). The expected amount is worked out on the server at
 * this moment and stored with the difference; when they differ, the cashier must say why (note). The shift row is
 * locked, so it cannot be closed twice or receive a movement while closing.
 */
class CloseCashShift
{
    /**
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(CashShift $shift, User $user, int $countedCash, ?string $note = null): CashShift
    {
        return DB::transaction(function () use ($shift, $user, $countedCash, $note) {
            /** @var CashShift $locked */
            $locked = CashShift::query()->lockForUpdate()->findOrFail($shift->id);
            if (! $locked->isOpen()) {
                throw new ConflictHttpException('This shift is already closed.');
            }

            $now = now();
            $expected = ShiftSummary::for($locked, $now)['expected_cash'];
            $difference = $countedCash - $expected;
            if ($difference !== 0 && ($note === null || trim($note) === '')) {
                throw ValidationException::withMessages([
                    'note' => 'The count differs from the expected cash by '.Money::format(abs($difference)).' ('.($difference < 0 ? 'short' : 'over').'): say why.',
                ]);
            }

            $locked->forceFill([
                'open_store_id' => null,
                'closed_by' => $user->id,
                'closed_at' => $now,
                'counted_cash' => $countedCash,
                'expected_cash' => $expected,
                'difference' => $difference,
                'close_note' => $note === null ? null : trim($note),
            ])->save();

            Audit::record(
                AuditEvent::CashShiftClosed,
                "Closed cash drawer {$locked->code}: counted {$countedCash} VND, expected {$expected} VND (difference {$difference})",
                $locked,
                $user,
                $locked->store_id,
                context: ['counted_cash' => $countedCash, 'expected_cash' => $expected, 'difference' => $difference, 'note' => $locked->close_note],
            );

            if ($difference !== 0) {
                $this->notifyDifference($locked, $difference);
            }

            return $locked;
        });
    }

    /** Managers hear about a count that does not match; sent after commit. */
    private function notifyDifference(CashShift $shift, int $difference): void
    {
        $store = $shift->store;

        ManagementActivity::dispatch(
            $store->company_id,
            $store->id,
            'cash_difference',
            'Cash drawer difference',
            $difference < 0 ? 'Shift :code at :store closed :amount short.' : 'Shift :code at :store closed :amount over.',
            ['store_id' => $store->id, 'cash_shift_id' => $shift->id],
            ['code' => $shift->code, 'store' => $store->name, 'amount' => Money::format(abs($difference))],
        );
    }
}
