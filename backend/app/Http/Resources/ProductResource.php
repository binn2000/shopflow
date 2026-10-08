<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * sku / barcode / price / cost_price are the default variant's values (backward-compatible shortcut, ADR-014).
 * Money fields are integer VND (ADR-013).
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ref = fn ($model) => $model ? ['id' => $model->id, 'name' => $model->name] : null;
        $default = $this->defaultVariant;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $default?->sku,
            'barcode' => $default?->barcode,
            'description' => $this->description,
            'price' => $default?->price,
            'cost_price' => $default?->cost_price,
            'vat_rate' => $this->vat_rate,
            'track_inventory' => $this->track_inventory,
            'is_active' => $this->is_active,
            'category' => $this->whenLoaded('category', fn () => $ref($this->category)),
            'brand' => $this->whenLoaded('brand', fn () => $ref($this->brand)),
            'unit' => $this->whenLoaded('unit', fn () => $ref($this->unit)),
            'default_variant_id' => $default?->id,
            'variants_count' => $this->whenCounted('variants'),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
