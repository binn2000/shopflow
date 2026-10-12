<?php

namespace App\Http\Resources;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseOrder */
class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'store' => ['id' => $this->store->id, 'name' => $this->store->name, 'code' => $this->store->code],
            'supplier' => ['id' => $this->supplier->id, 'code' => $this->supplier->code, 'name' => $this->supplier->name],
            'expected_at' => $this->expected_at?->toDateString(),
            'note' => $this->note,
            'total' => $this->total,
            'created_by' => $this->whenLoaded('creator', fn () => $user($this->creator)),
            'ordered_by' => $this->whenLoaded('orderer', fn () => $user($this->orderer)),
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $user($this->canceller)),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'closed_by' => $this->whenLoaded('closer', fn () => $user($this->closer)),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'status_reason' => $this->status_reason,
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (PurchaseOrderItem $i) => [
                'product_variant_id' => $i->product_variant_id,
                'sku' => $i->variant->sku,
                'variant_name' => $i->variant->name,
                'product_name' => $i->variant->product?->name,
                'quantity_ordered' => $i->quantity_ordered,
                'quantity_received' => $i->quantity_received,
                'quantity_returned' => $i->quantity_returned,
                'returnable' => $i->returnable(),
                'remaining' => $i->remaining(),
                'unit_cost' => $i->unit_cost,
                'line_total' => $i->quantity_ordered * $i->unit_cost,
            ])),
            'receipts' => $this->whenLoaded('receipts', fn () => $this->receipts->map(fn (GoodsReceipt $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'total' => $r->total,
                'note' => $r->note,
                'received_by' => $user($r->receiver),
                'created_at' => $r->created_at->toIso8601String(),
                'items' => $r->items->map(fn (GoodsReceiptItem $ri) => [
                    'product_variant_id' => $ri->product_variant_id,
                    'sku' => $ri->variant->sku,
                    'quantity' => $ri->quantity,
                    'unit_cost' => $ri->unit_cost,
                ]),
            ])),
            'supplier_returns' => $this->whenLoaded('supplierReturns', fn () => SupplierReturnResource::collection($this->supplierReturns)),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
