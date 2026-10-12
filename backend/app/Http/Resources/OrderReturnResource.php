<?php

namespace App\Http\Resources;

use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderReturn */
class OrderReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'order_id' => $this->order_id,
            'reason' => $this->reason,
            'refund_method' => $this->refund_method->value,
            'refund_amount' => $this->refund_amount,
            'refund_vat' => $this->refund_vat,
            'restock' => $this->restock,
            'note' => $this->note,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderReturnItem $i) => [
                'order_item_id' => $i->order_item_id,
                'product_variant_id' => $i->product_variant_id,
                'quantity' => $i->quantity,
                'refund_amount' => $i->refund_amount,
                'refund_vat' => $i->refund_vat,
            ])),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
