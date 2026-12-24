<?php

namespace App\Http\Resources;

use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\StockHoldEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OnlineOrder */
class OnlineOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'fulfilment' => $this->fulfilment->value,
            'customer_name' => $this->customer_name,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'delivery_area' => $this->delivery_area,
            'note' => $this->note,
            'total' => $this->total,
            'delivery_fee' => $this->delivery_fee,
            'amount_due' => $this->amountDue(),
            'payment_method' => $this->payment_method->value,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'holds_stock' => $this->holdsStock(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'order_id' => $this->order_id,
            'cancel_reason' => $this->cancel_reason,
            'overdue' => $this->isOverdue(),
            'refund_due' => $this->refundDue(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'refund_method' => $this->refund_method,
            'refund_note' => $this->refund_note,
            'hold_events' => $this->whenLoaded('holdEvents', fn () => $this->holdEvents->map(fn (StockHoldEvent $e) => [
                'type' => $e->type,
                'reason' => $e->reason,
                'product_variant_id' => $e->product_variant_id,
                'quantity' => $e->quantity,
                'effective_at' => $e->effective_at->toIso8601String(),
            ])->values()),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OnlineOrderItem $i) => [
                'product_name' => $i->product_name,
                'variant_name' => $i->variant_name,
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'total' => $i->total,
            ])->values()),
        ];
    }
}
