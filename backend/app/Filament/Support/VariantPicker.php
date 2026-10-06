<?php

namespace App\Filament\Support;

use App\Models\ProductVariant;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searchable select of the current company's stock-tracked variants: "Product · Variant (SKU)".
 * The server-side actions re-validate the ids (company + tracking).
 */
final class VariantPicker
{
    public static function make(string $name = 'product_variant_id'): Select
    {
        return Select::make($name)
            ->label('Product')
            ->searchable()
            ->required()
            ->distinct()
            ->getSearchResultsUsing(fn (string $search) => self::options($search))
            ->getOptionLabelUsing(fn ($value) => self::options(null, (int) $value)[(int) $value] ?? null);
    }

    /**
     * @return array<int, string>
     */
    public static function options(?string $search, ?int $id = null): array
    {
        $like = $search === null ? null : '%'.addcslashes($search, '%_\\').'%';

        return ProductVariant::query()
            ->where('company_id', Filament::getTenant()?->getKey())
            ->whereHas('product', fn (Builder $q) => $q->where('track_inventory', true))
            ->when($id !== null, fn (Builder $q) => $q->whereKey($id))
            ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('sku', 'like', $like)
                ->orWhere('barcode', $search)
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like))))
            ->with('product:id,name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (ProductVariant $v) => [$v->id => self::label($v)])
            ->all();
    }

    public static function label(ProductVariant $v): string
    {
        $name = $v->name === ProductVariant::DEFAULT_NAME ? $v->product->name : "{$v->product->name} · {$v->name}";

        return "{$name} ({$v->sku})";
    }
}
