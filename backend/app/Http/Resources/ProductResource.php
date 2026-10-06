<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'description' => $this->description,
            'price' => $this->price,
            'cost_price' => $this->cost_price,
            'track_inventory' => $this->track_inventory,
            'is_active' => $this->is_active,
            'category' => $this->whenLoaded('category', fn () => $ref($this->category)),
            'brand' => $this->whenLoaded('brand', fn () => $ref($this->brand)),
            'unit' => $this->whenLoaded('unit', fn () => $ref($this->unit)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
