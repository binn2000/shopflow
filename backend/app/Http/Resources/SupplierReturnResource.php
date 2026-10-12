<?php

namespace App\Http\Resources;

use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupplierReturn */
class SupplierReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'total' => $this->total,
            'reason' => $this->reason,
            'store' => $this->whenLoaded('store', fn () => ['id' => $this->store->id, 'name' => $this->store->name]),
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'code' => $this->supplier->code, 'name' => $this->supplier->name]),
            'purchase_order' => $this->whenLoaded('purchaseOrder', fn () => ['id' => $this->purchaseOrder->id, 'code' => $this->purchaseOrder->code]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (SupplierReturnItem $i) => [
                'product_variant_id' => $i->product_variant_id,
                'sku' => $i->variant->sku,
                'variant_name' => $i->variant->name,
                'quantity' => $i->quantity,
                'unit_cost' => $i->unit_cost,
                'line_total' => $i->quantity * $i->unit_cost,
            ])),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
