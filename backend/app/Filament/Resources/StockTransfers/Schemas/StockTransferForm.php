<?php

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Filament\Support\StoreScope;
use App\Filament\Support\VariantPicker;
use App\Models\Store;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Send form. Applying is done by SendStockTransfer (same action as the API). */
class StockTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        $tenant = fn () => Filament::getTenant()?->getKey();

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('from_store_id')
                    ->label('From (source)')
                    ->options(fn () => StoreScope::apply(Store::query()->where('company_id', $tenant()), 'stores.id')
                        ->orderBy('name')->pluck('name', 'id'))
                    ->required()
                    ->live(),
                Select::make('to_store_id')
                    ->label('To (destination)')
                    ->options(fn (Get $get) => Store::query()
                        ->where('company_id', $tenant())
                        ->where('is_active', true)
                        ->when($get('from_store_id'), fn ($q, $from) => $q->whereKeyNot($from))
                        ->orderBy('name')->pluck('name', 'id'))
                    ->required()
                    ->different('from_store_id'),
                Textarea::make('note')->maxLength(500)->columnSpanFull(),
            ]),
            Repeater::make('items')
                ->minItems(1)
                ->maxItems(200)
                ->columns(2)
                ->defaultItems(1)
                ->schema([
                    VariantPicker::make(),
                    TextInput::make('quantity')->integer()->required()->minValue(1)->maxValue(1_000_000),
                ]),
        ]);
    }
}
