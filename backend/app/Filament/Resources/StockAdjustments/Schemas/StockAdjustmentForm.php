<?php

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Enums\StockAdjustmentReason;
use App\Filament\Support\StoreScope;
use App\Models\ProductVariant;
use App\Models\Store;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Multi-line adjustment / stock count. Applying is done by CreateStockAdjustment (the same action as the API).
 */
class StockAdjustmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('store_id')
                    ->label('Store')
                    ->options(fn () => StoreScope::apply(Store::query()->where('company_id', Filament::getTenant()?->getKey()), 'stores.id')
                        ->orderBy('name')->pluck('name', 'id'))
                    ->required(),
                Select::make('reason')
                    ->options(collect(StockAdjustmentReason::cases())->mapWithKeys(fn (StockAdjustmentReason $r) => [$r->value => $r->label()]))
                    ->required(),
                Textarea::make('note')->maxLength(500)->columnSpanFull(),
            ]),
            Repeater::make('items')
                ->minItems(1)
                ->maxItems(200)
                ->columns(3)
                ->defaultItems(1)
                ->schema([
                    Select::make('product_variant_id')
                        ->label('Product')
                        ->searchable()
                        ->required()
                        ->distinct()
                        ->getSearchResultsUsing(fn (string $search) => self::variantOptions($search))
                        ->getOptionLabelUsing(fn ($value) => self::variantOptions(null, (int) $value)[(int) $value] ?? null),
                    ToggleButtons::make('mode')
                        ->options(['change' => 'Change (±)', 'count' => 'Counted'])
                        ->default('change')
                        ->inline()
                        ->required()
                        ->live(),
                    TextInput::make('quantity')
                        ->integer()
                        ->required()
                        ->minValue(fn (Get $get) => $get('mode') === 'count' ? 0 : -1_000_000)
                        ->maxValue(1_000_000)
                        ->notIn(fn (Get $get) => $get('mode') === 'count' ? [] : [0])
                        ->helperText(fn (Get $get) => $get('mode') === 'count' ? 'Quantity actually on the shelf' : 'e.g. 10 or -2'),
                ]),
        ]);
    }

    /**
     * Tracked, non-deleted variants of the current company: "Product · Variant (SKU)".
     *
     * @return array<int, string>
     */
    private static function variantOptions(?string $search, ?int $id = null): array
    {
        return ProductVariant::query()
            ->where('company_id', Filament::getTenant()?->getKey())
            ->whereHas('product', fn (Builder $q) => $q->where('track_inventory', true))
            ->when($id !== null, fn (Builder $q) => $q->whereKey($id))
            ->when($search !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('sku', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('barcode', $search)
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))))
            ->with('product:id,name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (ProductVariant $v) => [
                $v->id => ($v->name === ProductVariant::DEFAULT_NAME ? $v->product->name : "{$v->product->name} · {$v->name}")." ({$v->sku})",
            ])
            ->all();
    }
}
