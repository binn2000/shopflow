<?php

namespace App\Filament\Resources\Exports;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\ExportStatus;
use App\Enums\ExportType;
use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\Exports\Pages\ListExports;
use App\Models\Export;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;

/**
 * The signed-in user's CSV exports: request one (page header), download it when the worker has built it.
 *
 * @extends resource<Export>
 */
class ExportResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Export::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('type')->label(__('Type'))->formatStateUsing(fn (ExportType $state) => __($state->label())),
                TextColumn::make('store.name')->label(__('Store')),
                TextColumn::make('from_date')->label(__('From'))->date()->placeholder('—'),
                TextColumn::make('to_date')->label(__('To'))->date()->placeholder('—'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (ExportStatus $state) => __(ucfirst($state->value))),
                TextColumn::make('rows')->label(__('Rows'))->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->recordActions([
                Action::make('download')
                    ->label(__('Download'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (Export $record) => $record->isDownloadable() && self::user()->canAccessStore($record->store))
                    ->action(function (Export $record) {
                        $user = self::user();
                        Audit::record(AuditEvent::ExportLinkIssued, "{$user->name} opened export {$record->file_name}", $record, $user, $record->store_id);

                        return redirect(URL::temporarySignedRoute('exports.download', now()->addMinutes((int) config('exports.link_minutes')), ['export' => $record->id]));
                    }),
            ]);
    }

    /** @return Builder<Export> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', self::user()->id)->with('store');
    }

    public static function getPages(): array
    {
        return ['index' => ListExports::route('/')];
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
