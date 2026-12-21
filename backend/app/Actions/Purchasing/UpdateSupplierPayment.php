<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\PaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Purchasing\Payables;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Corrects a supplier payment (ADR-029): amount, method, date, reference or note. The purchase order it names
 * cannot change (void it and record a new one). The amount is checked as if this payment did not exist, so a
 * correction can never push the total — or the order — into a negative balance. The audit trail keeps old and
 * new values. The supplier row is locked like when recording.
 */
class UpdateSupplierPayment
{
    /**
     * @param  array{amount?: int, method?: string, paid_at?: string, reference?: string|null, note?: string|null}  $changes
     *
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(SupplierPayment $payment, User $user, array $changes): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $user, $changes) {
            Supplier::withTrashed()->lockForUpdate()->findOrFail($payment->supplier_id);
            /** @var SupplierPayment $locked */
            $locked = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->isVoided()) {
                throw new ConflictHttpException('A voided payment cannot be edited.');
            }

            $new = $locked->only(['amount', 'method', 'paid_at', 'reference', 'note']);
            $old = $new;
            $old['method'] = $locked->method->value;
            $old['paid_at'] = $locked->paid_at->toDateString();
            $new = $old;
            foreach (['amount', 'method', 'paid_at', 'reference', 'note'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $new[$field] = $changes[$field];
                }
            }
            $new['amount'] = (int) $new['amount'];

            if ($new['amount'] !== $old['amount']) {
                $owed = Payables::forSupplier($locked->supplier_id)['balance'] + $locked->amount;
                if ($new['amount'] > $owed) {
                    throw ValidationException::withMessages(['amount' => __('Only :amount is owed to this supplier.', ['amount' => Money::format(max(0, $owed))])]);
                }
                if ($locked->purchase_order_id !== null) {
                    $orderOwed = Payables::forPurchaseOrder($locked->purchase_order_id)['balance'] + $locked->amount;
                    if ($new['amount'] > $orderOwed) {
                        throw ValidationException::withMessages(['amount' => __('Only :amount is owed on this purchase order.', ['amount' => Money::format(max(0, $orderOwed))])]);
                    }
                }
            }
            if ($new === $old) {
                return $locked;
            }

            $locked->forceFill([
                'amount' => $new['amount'],
                'method' => PaymentMethod::from($new['method']),
                'paid_at' => $new['paid_at'],
                'reference' => $new['reference'],
                'note' => $new['note'],
            ])->save();

            Audit::record(
                AuditEvent::SupplierPaymentUpdated,
                "Edited supplier payment {$locked->code} ({$old['amount']} → {$new['amount']} VND)",
                $locked,
                $user,
                null,
                $locked->company_id,
                old: $old,
                new: $new,
                context: ['supplier_id' => $locked->supplier_id],
            );

            return $locked;
        });
    }
}
