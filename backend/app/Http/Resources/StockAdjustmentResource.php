<?php

namespace App\Http\Resources;

use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockAdjustment */
class StockAdjustmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'store_id' => $this->store_id,
            'reason' => $this->reason->value,
            'reason_label' => $this->reason->label(),
            'note' => $this->note,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (StockAdjustmentItem $item) => [
                'product_variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'variant_name' => $item->variant->name,
                'product_name' => $item->variant->product?->name,
                'counted_quantity' => $item->counted_quantity,
                'quantity_change' => $item->quantity_change,
                'quantity_before' => $item->quantity_before,
                'quantity_after' => $item->quantity_after,
            ])),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
