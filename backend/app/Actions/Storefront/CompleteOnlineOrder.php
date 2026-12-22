<?php

namespace App\Actions\Storefront;

use App\Actions\Orders\Checkout;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\OnlineOrderStatus;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Staff hand the goods over and take the cash: the web order becomes an ordinary sale through Checkout
 * (stock, payment, numbering), at the prices the customer was shown.
 */
class CompleteOnlineOrder
{
    public function __construct(private readonly Checkout $checkout) {}

    public function execute(OnlineOrder $order, User $staff): OnlineOrder
    {
        return DB::transaction(function () use ($order, $staff) {
            $locked = OnlineOrder::query()->with(['items', 'store'])->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OnlineOrderStatus::Pending) {
                throw new ConflictHttpException('This order was already handled.');
            }

            $items = $locked->items;
            $result = $this->checkout->execute($locked->store, $staff, $locked->uuid, [
                'lines' => array_values($items->map(fn (OnlineOrderItem $i) => ['product_variant_id' => $i->product_variant_id, 'quantity' => $i->quantity])->all()),
                'new_customer' => ['name' => $locked->customer_name, 'phone' => $locked->phone],
                'expected_total' => $locked->total,
                'payments' => [['method' => 'cash', 'amount' => $locked->total]],
                'note' => "Online order {$locked->code}",
            ], agreedPrices: $items->mapWithKeys(fn (OnlineOrderItem $i) => [$i->product_variant_id => ['unit_price' => $i->unit_price, 'vat_rate' => $i->vat_rate]])->all());

            $locked->forceFill(['status' => OnlineOrderStatus::Completed, 'order_id' => $result->order->id, 'handled_by' => $staff->id, 'handled_at' => now()])->save();
            Audit::record(AuditEvent::OnlineOrderCompleted, "{$staff->name} sold {$locked->code} as {$result->order->code}", $locked, $staff, $locked->store_id);

            return $locked;
        });
    }
}
