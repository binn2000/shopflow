<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Voids a supplier payment (ADR-029): it stays in the ledger with who voided it and why, but no longer counts as
 * paid, so the amount owed goes back up. Voiding twice is refused (409) under the supplier row lock.
 */
class VoidSupplierPayment
{
    /** @throws ConflictHttpException */
    public function execute(SupplierPayment $payment, User $user, string $reason): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $user, $reason) {
            Supplier::withTrashed()->lockForUpdate()->findOrFail($payment->supplier_id);
            /** @var SupplierPayment $locked */
            $locked = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->isVoided()) {
                throw new ConflictHttpException('This payment is already voided.');
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason])->save();

            Audit::record(
                AuditEvent::SupplierPaymentVoided,
                "Voided supplier payment {$locked->code} ({$locked->amount} VND)",
                $locked,
                $user,
                null,
                $locked->company_id,
                context: ['supplier_id' => $locked->supplier_id, 'amount' => $locked->amount, 'reason' => $reason],
            );

            return $locked;
        });
    }
}
