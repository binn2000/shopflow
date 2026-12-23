<?php

namespace App\Http\Resources;

use App\Models\StockConflict;
use App\Storefront\StockConflicts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockConflict */
class StockConflictResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'product_variant_id' => $this->product_variant_id,
            'sku' => $this->variant?->sku,
            'product_name' => $this->variant?->product?->name,
            'shortage' => $this->shortage,
            'shortage_now' => app(StockConflicts::class)->shortage($this->store_id, $this->product_variant_id),
            'order_code' => $this->order?->code,
            'online_order_code' => $this->onlineOrder?->code,
            'created_at' => $this->created_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'resolution_note' => $this->resolution_note,
        ];
    }
}
