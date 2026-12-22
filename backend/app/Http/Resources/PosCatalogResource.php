<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * One sellable variant as stored on a till for offline selling (ADR-035). Same shape as the POS lookup,
 * without the cost price: a till never needs it and the device keeps this data.
 */
class PosCatalogResource extends VariantLookupResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Arr::except(parent::toArray($request), ['cost_price', 'sort_order', 'is_default']);
    }
}
