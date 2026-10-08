<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;

/**
 * Variant + the product data a POS line needs. Money is integer VND (ADR-013).
 *
 * @mixin ProductVariant
 */
class VariantLookupResource extends ProductVariantResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->product;

        return [
            ...parent::toArray($request),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'track_inventory' => $product->track_inventory,
                'vat_rate' => $product->vat_rate,
                'unit' => $product->unit ? ['id' => $product->unit->id, 'name' => $product->unit->name] : null,
                'category' => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
            ],
        ];
    }
}
