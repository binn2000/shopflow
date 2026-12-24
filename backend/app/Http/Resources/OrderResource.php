<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;
        // Quantity already brought back per order line (only when the returns are loaded).
        $returned = $this->relationLoaded('returns')
            ? $this->returns->flatMap->items->groupBy('order_item_id')->map(fn ($rows) => (int) $rows->sum('quantity'))
            : collect();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'store' => ['id' => $this->store->id, 'name' => $this->store->name, 'code' => $this->store->code, 'address' => $this->store->address, 'phone' => $this->store->phone],
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'code' => $this->customer->code,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ] : null,
            'cashier' => $user($this->cashier),
            'gross_total' => $this->gross_total,
            'line_discount_total' => $this->line_discount_total,
            'subtotal' => $this->subtotal,
            'order_discount_input' => $this->order_discount_type
                ? ['type' => $this->order_discount_type, 'value' => $this->order_discount_value]
                : null,
            'order_discount' => $this->order_discount,
            'total' => $this->total,
            'delivery_fee' => $this->relationLoaded('onlineOrder') ? (int) $this->onlineOrder?->delivery_fee : 0,
            'vat_total' => $this->vat_total,
            'vat_by_rate' => (object) $this->vat_breakdown, // keep a JSON object even for a lone rate 0
            'paid_total' => $this->paid_total,
            'change_due' => $this->change_due,
            'returned_total' => $this->relationLoaded('returns')
                ? (int) $this->returns->sum('refund_amount')
                : (int) ($this->returns_sum_refund_amount ?? 0),
            'discount_approved_by' => $this->whenLoaded('discountApprover', fn () => $user($this->discountApprover)),
            'note' => $this->note,
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $user($this->canceller)),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'returned_quantity' => (int) ($returned[$i->id] ?? 0),
                'product_variant_id' => $i->product_variant_id,
                'product_name' => $i->product_name,
                'variant_name' => $i->variant_name,
                'sku' => $i->sku,
                'unit_price' => $i->unit_price,
                'vat_rate' => $i->vat_rate,
                'quantity' => $i->quantity,
                'gross' => $i->gross,
                'discount_input' => $i->discount_type ? ['type' => $i->discount_type, 'value' => $i->discount_value] : null,
                'line_discount' => $i->line_discount,
                'order_discount_share' => $i->order_discount_share,
                'total' => $i->total,
                'vat' => $i->vat,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn (Payment $p) => [
                'id' => $p->id,
                'method' => $p->method->value,
                'amount' => $p->amount,
                'tendered' => $p->tendered,
                'change' => $p->change,
                'reference' => $p->reference,
                'status' => $p->status->value,
                'refunded_at' => $p->refunded_at?->toIso8601String(),
            ])),
            'returns' => $this->whenLoaded('returns', fn () => OrderReturnResource::collection($this->returns)),
            'is_offline' => $this->is_offline,
            'needs_review' => $this->needs_review,
            'review_flags' => $this->review_flags ?? [],
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $user($this->reviewer)),
            'review_note' => $this->review_note,
            'device_sold_at' => $this->device_sold_at?->toIso8601String(),
            'synced_at' => $this->synced_at?->toIso8601String(),
            'clock_skew_seconds' => $this->clock_skew_seconds,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
