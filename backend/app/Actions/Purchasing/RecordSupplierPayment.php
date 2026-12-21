<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\PaymentMethod;
use App\Events\ManagementActivity;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Purchasing\Payables;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records money paid to a supplier (ADR-027). The supplier row is locked, so two payments cannot both
 * pass the check against the same balance; paying more than is owed (in total, or on the named purchase
 * order) is refused — an overpayment would be an advance, which is not modelled.
 */
class RecordSupplierPayment
{
    /**
     * @throws ValidationException
     */
    public function execute(
        Supplier $supplier,
        User $user,
        int $amount,
        PaymentMethod $method,
        string $paidAt,
        ?PurchaseOrder $order = null,
        ?string $reference = null,
        ?string $note = null,
    ): SupplierPayment {
        return DB::transaction(function () use ($supplier, $user, $amount, $method, $paidAt, $order, $reference, $note) {
            Supplier::withTrashed()->lockForUpdate()->findOrFail($supplier->id);

            if ($order !== null && ($order->supplier_id !== $supplier->id || $order->company_id !== $supplier->company_id)) {
                throw ValidationException::withMessages(['purchase_order_id' => 'This purchase order belongs to another supplier.']);
            }

            $owed = Payables::forSupplier($supplier->id)['balance'];
            if ($amount > $owed) {
                throw ValidationException::withMessages(['amount' => __('Only :amount is owed to this supplier.', ['amount' => Money::format(max(0, $owed))])]);
            }
            if ($order !== null) {
                $orderOwed = Payables::forPurchaseOrder($order->id)['balance'];
                if ($amount > $orderOwed) {
                    throw ValidationException::withMessages(['amount' => __('Only :amount is owed on :code.', ['amount' => Money::format(max(0, $orderOwed)), 'code' => $order->code])]);
                }
            }

            $payment = new SupplierPayment;
            $payment->forceFill([
                'company_id' => $supplier->company_id,
                'supplier_id' => $supplier->id,
                'purchase_order_id' => $order?->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt,
                'note' => $note,
                'created_by' => $user->id,
            ])->save();
            $payment->forceFill(['code' => 'PAY-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)])->save();

            Audit::record(
                AuditEvent::SupplierPaid,
                "Paid {$supplier->name} {$amount} VND ({$method->value}, {$payment->code})",
                $payment,
                $user,
                null,
                $supplier->company_id,
                context: ['supplier_id' => $supplier->id, 'purchase_order_id' => $order?->id, 'amount' => $amount, 'method' => $method->value, 'balance_before' => $owed],
            );

            ManagementActivity::dispatch(
                $supplier->company_id,
                $order?->store_id,
                'supplier_paid',
                'Payment recorded to :supplier',
                ':code: :amount VND by :method.',
                ['store_id' => $order?->store_id, 'supplier_id' => $supplier->id, 'supplier_payment_id' => $payment->id, 'purchase_order_id' => $order?->id],
                ['supplier' => $supplier->name, 'code' => $payment->code, 'amount' => $amount, 'method' => $method->value],
            );

            return $payment;
        });
    }
}
