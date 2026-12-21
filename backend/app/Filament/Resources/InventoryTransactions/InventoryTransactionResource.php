<?php

namespace App\Filament\Resources\InventoryTransactions;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\InventoryTransactions\Pages\ListInventoryTransactions;
use App\Filament\Resources\InventoryTransactions\Tables\InventoryTransactionsTable;
use App\Filament\Support\StoreScope;
use App\Models\InventoryTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only, append-only stock ledger (ADR-016).
 *
 * @extends resource<InventoryTransaction>
 */
class InventoryTransactionResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = InventoryTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock ledger';

    protected static ?string $modelLabel = 'stock movement';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return InventoryTransactionsTable::configure($table);
    }

    /**
     * @return Builder<InventoryTransaction>
     */
    public static function getEloquentQuery(): Builder
    {
        return StoreScope::apply(parent::getEloquentQuery(), 'inventory_transactions.store_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryTransactions::route('/'),
        ];
    }
}
