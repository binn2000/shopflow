<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Resources\AuditLogs\Schemas\AuditLogInfolist;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only audit trail (TASK-027, ADR-025) for users with audit.view. The policy has no create / update /
 * delete abilities, so the panel offers none either. Company comes from the Filament tenant; users without
 * access to every store see only their stores' entries and the company-wide ones (same rule as the API).
 *
 * @extends resource<AuditLog>
 */
class AuditLogResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $recordTitleAttribute = 'summary';

    // Filament treats a missing policy method as "allowed", so the trail is closed explicitly.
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
        return AuditLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AuditLogsTable::configure($table);
    }

    /** @return Builder<AuditLog> */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        /** @var User $user */
        $user = auth()->user();

        if (! $user->isSuperAdmin() && ! $user->hasPermission('stores.access_all')) {
            $query->where(fn (Builder $q) => $q->whereNull('store_id')->orWhereIn('store_id', $user->stores()->select('stores.id')));
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
