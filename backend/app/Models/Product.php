<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompanyCatalog;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Product = shared catalog data. SKU / price live on variants (ADR-014);
 * every product has exactly one default variant (simple products have only that one).
 */
#[Fillable(['category_id', 'brand_id', 'unit_id', 'name', 'description', 'vat_rate', 'track_inventory', 'is_active', 'image_path'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use Audited, HasFactory, SoftDeletes;

    use BelongsToCompanyCatalog;

    /** Product-level attributes accepted from input (variant shortcut fields excluded). */
    public const PRODUCT_FIELDS = ['category_id', 'brand_id', 'unit_id', 'name', 'description', 'vat_rate', 'track_inventory', 'is_active', 'image_path'];

    /** Shortcut fields on the product API that read/write the default variant. */
    public const DEFAULT_VARIANT_FIELDS = ['sku', 'barcode', 'price', 'cost_price'];

    protected static function booted(): void
    {
        // A replaced or removed picture is not kept on disk (soft delete keeps it).
        static::updated(function (Product $product) {
            $old = $product->getOriginal('image_path');
            if ($product->wasChanged('image_path') && is_string($old)) {
                Storage::disk('local')->delete($old);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vat_rate' => 'integer',
            'track_inventory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderByDesc('is_default')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasOne<ProductVariant, $this> */
    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /**
     * Name or any variant SKU contains the term, or a variant barcode equals it (literal % and _).
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $q) => $q
            ->where('products.name', 'like', $like)
            ->orWhereHas('variants', fn (Builder $v) => $v->where(
                fn (Builder $w) => $w->where('sku', 'like', $like)->orWhere('barcode', $term),
            )));
    }

    /**
     * Order by the default variant's price.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeOrderByDefaultPrice(Builder $query, string $direction = 'asc'): void
    {
        $query->orderBy(
            ProductVariant::query()
                ->select('price')
                ->whereColumn('product_variants.product_id', 'products.id')
                ->where('is_default', true)
                ->limit(1),
            $direction,
        );
    }
}
