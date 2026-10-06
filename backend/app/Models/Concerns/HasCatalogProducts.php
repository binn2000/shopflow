<?php

namespace App\Models\Concerns;

use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * For catalog lookups referenced by products (category, brand, unit).
 */
trait HasCatalogProducts
{
    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** Soft-deleted products still reference the row (FK restrict), so they count. */
    public function isUsedByProducts(): bool
    {
        return $this->products()->withTrashed()->exists();
    }
}
