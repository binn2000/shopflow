<?php

namespace App\Actions\Storefront;

use App\Actions\Cash\RecordCashMovement;
use App\Actions\Orders\Checkout;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\CashMovementType;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Models\CashShift;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Storefront\CustomerMail;
use App\Storefront\HoldJournal;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Staff hand the goods over: the web order becomes an ordinary sale through Checkout (stock, payment,
 * numbering) at the prices the customer was shown. The delivery fee is not goods revenue: cash for it goes
 * into the open drawer as a pay-in.
 */
class CompleteOnlineOrder
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly InventoryService $inventory,
        private readonly RecordCashMovement $movements,
        private readonly HoldJournal $journal,
    ) {}

    public function execute(OnlineOrder $order, User $staff): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff) {
            // Stock rows first, then the order: the same order of locks as a sale at the till.
            $this->inventory->lockedQuantities($order->store, array_values(array_map('intval', $order->items()->pluck('product_variant_id')->all())));
            $locked = OnlineOrder::query()->with(['items', 'store'])->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OnlineOrderStatus::Pending) {
                throw new ConflictHttpException('This order was already handled.');
            }
            if ($locked->payment_method === PaymentMethod::BankTransfer && $locked->paid_at === null) {
                throw new ConflictHttpException('Confirm the transfer before handing over the goods.');
            }

            // Stops holding its own goods, so the sale can take them. Rolled back if the sale fails.
            $locked->forceFill(['status' => OnlineOrderStatus::Completed, 'handled_by' => $staff->id, 'handled_at' => now()])->save();

            $items = $locked->items;
            $result = $this->checkout->execute($locked->store, $staff, $locked->uuid, [
                'lines' => array_values($items->map(fn (OnlineOrderItem $i) => ['product_variant_id' => $i->product_variant_id, 'quantity' => $i->quantity])->all()),
                'new_customer' => ['name' => $locked->customer_name, 'phone' => $locked->phone],
                'expected_total' => $locked->total,
                'payments' => [['method' => $locked->payment_method->value, 'amount' => $locked->total]],
                'note' => "Online order {$locked->code}",
            ], agreedPrices: $items->mapWithKeys(fn (OnlineOrderItem $i) => [$i->product_variant_id => ['unit_price' => $i->unit_price, 'vat_rate' => $i->vat_rate]])->all());

            if ($locked->delivery_fee > 0 && $locked->payment_method === PaymentMethod::Cash
                && $shift = CashShift::query()->where('open_store_id', $locked->store_id)->first()) {
                $this->movements->execute($shift, $staff, CashMovementType::PayIn, $locked->delivery_fee, "Delivery fee {$locked->code}");
            }

            $locked->forceFill(['order_id' => $result->order->id])->save();
            $this->journal->sold($locked, $staff, $result->order->id);
            Audit::record(AuditEvent::OnlineOrderCompleted, "{$staff->name} sold {$locked->code} as {$result->order->code}", $locked, $staff, $locked->store_id);
            CustomerMail::send($locked, 'completed');

            return $locked;
        });
    }
}
