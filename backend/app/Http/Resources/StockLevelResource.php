<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A variant with its stock in one store. Built from the stock query (quantity/threshold are selected columns).
 *
 * @mixin ProductVariant
 */
class StockLevelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $quantity = (int) $this->getAttribute('stock_quantity');
        $threshold = $this->getAttribute('stock_low_threshold');
        $threshold = $threshold === null ? null : (int) $threshold;

        return [
            'product_variant_id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->getAttribute('product_name'),
            'variant_name' => $this->name,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'is_active' => $this->is_active && (bool) $this->getAttribute('product_is_active'),
            'quantity' => $quantity,
            'low_stock_threshold' => $threshold,
            'is_low' => $threshold !== null && $quantity <= $threshold,
        ];
    }
}
