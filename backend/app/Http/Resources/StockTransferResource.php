<?php

namespace App\Http\Resources;

use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockTransfer */
class StockTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;
        $store = fn ($s) => ['id' => $s->id, 'name' => $s->name, 'code' => $s->code];

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'from_store' => $store($this->fromStore),
            'to_store' => $store($this->toStore),
            'note' => $this->note,
            'receive_note' => $this->receive_note,
            'sent_by' => $user($this->sender),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'received_by' => $user($this->receiver),
            'received_at' => $this->received_at?->toIso8601String(),
            'cancelled_by' => $user($this->canceller),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (StockTransferItem $item) => [
                'product_variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'variant_name' => $item->variant->name,
                'product_name' => $item->variant->product?->name,
                'quantity_sent' => $item->quantity_sent,
                'quantity_received' => $item->quantity_received,
                'shortage' => $item->shortage(),
            ])),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
