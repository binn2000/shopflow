<?php

namespace App\Filament\Resources\CashShifts;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\CashShifts\Pages\ListCashShifts;
use App\Filament\Resources\CashShifts\Pages\ViewCashShift;
use App\Filament\Resources\CashShifts\Schemas\CashShiftInfolist;
use App\Filament\Resources\CashShifts\Tables\CashShiftsTable;
use App\Filament\Support\StoreScope;
use App\Models\CashShift;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cash drawer history of the stores the user may see (ADR-031): who opened and closed, what was counted, what was
 * expected and the difference. Read-only here; the drawer is worked in the app.
 *
 * @extends resource<CashShift>
 */
class CashShiftResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = CashShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Cash shifts';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    // Filament treats a missing policy method as "allowed", so the ledger is closed explicitly.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return CashShiftInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CashShiftsTable::configure($table);
    }

    /** @return Builder<CashShift> */
    public static function getEloquentQuery(): Builder
    {
        return StoreScope::apply(parent::getEloquentQuery(), 'store_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashShifts::route('/'),
            'view' => ViewCashShift::route('/{record}'),
        ];
    }
}
