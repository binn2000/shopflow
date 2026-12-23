<?php

namespace App\Storefront;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the public shop may show and sell: active products and variants of the online store's company. */
class Catalog
{
    /** @return Builder<Product> */
    public function products(Store $store): Builder
    {
        return Product::query()
            ->where('company_id', $store->company_id)
            ->where('is_active', true)
            ->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where('price', '>', 0))
            ->with(['variants' => fn ($v) => $v->where('is_active', true)->where('price', '>', 0)->orderByDesc('is_default')->orderBy('name')]);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, ProductVariant> keyed by id
     */
    public function variants(Store $store, array $ids): Collection
    {
        return ProductVariant::query()
            ->whereIn('id', $ids)
            ->where('company_id', $store->company_id)
            ->where('is_active', true)
            ->where('price', '>', 0) // free extras such as carrier bags are not ordered online
            ->whereHas('product', fn (Builder $p) => $p->where('is_active', true))
            ->with('product')
            ->get()
            ->keyBy('id');
    }

    /**
     * How many of each variant the online store can offer; null = not stock-tracked (always available).
     *
     * @param  Collection<int, ProductVariant>  $variants  with their product loaded
     * @return array<int, int|null>
     */
    public function available(Store $store, Collection $variants): array
    {
        $stock = Inventory::query()->where('store_id', $store->id)->whereIn('product_variant_id', $variants->pluck('id'))->pluck('quantity', 'product_variant_id');

        $held = app(Reservations::class)->held($store->id, array_values($variants->pluck('id')->all()));

        return $variants->mapWithKeys(fn (ProductVariant $v) => [
            $v->id => $v->product->track_inventory ? max(0, (int) ($stock[$v->id] ?? 0) - ($held[$v->id] ?? 0)) : null,
        ])->all();
    }
}
