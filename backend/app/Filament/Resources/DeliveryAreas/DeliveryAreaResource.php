<?php

namespace App\Filament\Resources\DeliveryAreas;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\DeliveryAreas\Pages\ManageDeliveryAreas;
use App\Models\DeliveryArea;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Home-delivery areas of the web shop with their fees.
 *
 * @extends resource<DeliveryArea>
 */
class DeliveryAreaResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = DeliveryArea::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(100)
                ->scopedUnique(ignoreRecord: true),
            TextInput::make('fee')->label(__('Delivery fee'))->required()->integer()->minValue(0)->maxValue(Money::MAX)->suffix('₫'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('fee')->label(__('Delivery fee'))->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDeliveryAreas::route('/')];
    }
}
