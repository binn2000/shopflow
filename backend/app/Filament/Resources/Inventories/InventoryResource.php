<?php

namespace App\Filament\Resources\Inventories;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\Inventories\Pages\ListInventories;
use App\Filament\Resources\Inventories\Tables\InventoriesTable;
use App\Filament\Support\StoreScope;
use App\Models\Inventory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only stock levels (rows exist once a variant has been stocked in a store).
 *
 * @extends resource<Inventory>
 */
class InventoryResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Inventory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock';

    protected static ?string $modelLabel = 'stock level';

    protected static ?int $navigationSort = 0;

    public static function table(Table $table): Table
    {
        return InventoriesTable::configure($table);
    }

    /**
     * @return Builder<Inventory>
     */
    public static function getEloquentQuery(): Builder
    {
        return StoreScope::apply(parent::getEloquentQuery(), 'inventories.store_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventories::route('/'),
        ];
    }
}
