<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Filament\Support\StoreScope;
use App\Filament\Support\VariantPicker;
use App\Models\Store;
use App\Models\Supplier;
use App\Support\Money;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Draft form. Saving goes through Create/UpdatePurchaseOrder (same rules as the API). */
class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        $tenant = fn () => Filament::getTenant()?->getKey();

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('store_id')
                    ->label('Receiving store')
                    ->options(fn () => StoreScope::apply(Store::query()->where('company_id', $tenant()), 'stores.id')
                        ->orderBy('name')->pluck('name', 'id'))
                    ->required()
                    ->disabledOn('edit'),
                Select::make('supplier_id')
                    ->label('Supplier')
                    ->options(fn () => Supplier::query()->where('company_id', $tenant())->where('is_active', true)
                        ->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->required(),
                DatePicker::make('expected_at')->label('Expected delivery'),
                Textarea::make('note')->maxLength(500),
            ]),
            Repeater::make('items')
                ->minItems(1)
                ->maxItems(200)
                ->columns(3)
                ->defaultItems(1)
                ->schema([
                    VariantPicker::make(),
                    TextInput::make('quantity')->integer()->required()->minValue(1)->maxValue(1_000_000),
                    TextInput::make('unit_cost')->label('Unit cost (VND)')->integer()->required()->minValue(0)->maxValue(Money::MAX),
                ]),
        ]);
    }
}
