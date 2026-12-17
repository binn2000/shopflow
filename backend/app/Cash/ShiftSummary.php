<?php

namespace App\Cash;

use App\Enums\CashMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\CashShift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the drawer should hold, worked out from the documents of the store inside the shift's time window
 * [opened_at, closed_at or now] (both ends included: the count follows the last sale) — nothing is stored while the shift runs (ADR-031):
 *
 *   expected = opening float + cash taken for sales − cash given back for cancelled sales
 *              − cash refunded for returns + pay ins − pay outs
 *
 * Cash taken is what was applied to orders (the change handed back is already netted out). A sale cancelled
 * later gives its cash back in the shift in which it is cancelled. Card and bank-transfer takings are shown for
 * information; they never enter the drawer.
 */
final class ShiftSummary
{
    /** @return array<string, mixed> */
    public static function for(CashShift $shift, ?Carbon $until = null): array
    {
        $from = $shift->opened_at;
        $to = $shift->closed_at ?? $until ?? now();

        $sales = fn (string $method) => (int) DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.store_id', $shift->store_id)
            ->where('payments.method', $method)
            ->where('orders.created_at', '>=', $from)
            ->where('orders.created_at', '<=', $to)
            ->sum('payments.amount');

        $cashSales = $sales(PaymentMethod::Cash->value);
        $salesCount = (int) DB::table('orders')
            ->where('store_id', $shift->store_id)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->count();

        $cashCancelled = (int) DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.store_id', $shift->store_id)
            ->where('orders.status', OrderStatus::Cancelled->value)
            ->where('payments.method', PaymentMethod::Cash->value)
            ->where('orders.cancelled_at', '>=', $from)
            ->where('orders.cancelled_at', '<=', $to)
            ->sum('payments.amount');

        $cashReturns = (int) DB::table('order_returns')
            ->where('store_id', $shift->store_id)
            ->where('refund_method', PaymentMethod::Cash->value)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->sum('refund_amount');

        $movement = fn (CashMovementType $type) => (int) DB::table('cash_movements')
            ->where('cash_shift_id', $shift->id)
            ->where('type', $type->value)
            ->sum('amount');
        $payIn = $movement(CashMovementType::PayIn);
        $payOut = $movement(CashMovementType::PayOut);

        return [
            'opening_float' => $shift->opening_float,
            'cash_sales' => $cashSales,
            'cash_cancellations' => $cashCancelled,
            'cash_returns' => $cashReturns,
            'pay_in' => $payIn,
            'pay_out' => $payOut,
            'expected_cash' => $shift->opening_float + $cashSales - $cashCancelled - $cashReturns + $payIn - $payOut,
            'orders_count' => $salesCount,
            'card_sales' => $sales(PaymentMethod::Card->value),
            'bank_transfer_sales' => $sales(PaymentMethod::BankTransfer->value),
        ];
    }
}
