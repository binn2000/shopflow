<?php

namespace App\Actions\Storefront;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Models\OnlineOrder;
use App\Models\User;
use App\Services\InventoryService;
use App\Storefront\CustomerMail;
use App\Storefront\StockConflicts;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Staff saw the customer's transfer on the bank account, or the payment provider reported it (no staff). A paid order holds its goods until it is handled.
 * Money that arrives after the order was cancelled is recorded too, so it shows up as a refund to make.
 */
class ConfirmOnlinePayment
{
    public function __construct(private readonly InventoryService $inventory, private readonly StockConflicts $conflicts) {}

    public function execute(OnlineOrder $order, ?User $staff): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff) {
            $ids = array_values(array_map('intval', $order->items()->pluck('product_variant_id')->all()));
            // Stock rows before the order row, like every other path that holds or sells.
            $this->inventory->lockedQuantities($order->store, $ids);
            $locked = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === OnlineOrderStatus::Completed) {
                throw new ConflictHttpException('This order was already handled.');
            }
            if ($locked->payment_method !== PaymentMethod::BankTransfer || $locked->paid_at !== null) {
                throw new ConflictHttpException('This order is not waiting for a transfer.');
            }
            $wasHolding = $locked->holdsStock();
            $locked->forceFill(['paid_at' => now(), 'paid_by' => $staff?->id])->save();
            // It had expired: the goods it now holds again may have been sold meanwhile.
            if (! $wasHolding && $locked->status === OnlineOrderStatus::Pending) {
                $this->conflicts->detect($locked->store, $ids, 'late_payment_short', onlineOrderId: $locked->id);
            }
            Audit::record(AuditEvent::OnlineOrderPaid, ($staff->name ?? 'SePay')." confirmed the transfer for {$locked->code}", $locked, $staff, $locked->store_id);
            CustomerMail::send($locked, 'paid');

            return $locked;
        });
    }
}
