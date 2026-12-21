<?php

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Enums\StockAdjustmentReason;
use App\Filament\Support\StoreScope;
use App\Filament\Support\VariantPicker;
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
                    ->options(collect(StockAdjustmentReason::cases())->mapWithKeys(fn (StockAdjustmentReason $r) => [$r->value => __($r->label())]))
                    ->required(),
                Textarea::make('note')->maxLength(500)->columnSpanFull(),
            ]),
            Repeater::make('items')
                ->minItems(1)
                ->maxItems(200)
                ->columns(3)
                ->defaultItems(1)
                ->schema([
                    VariantPicker::make(),
                    ToggleButtons::make('mode')
                        ->options(['change' => __('Change (±)'), 'count' => __('Counted')])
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
}
