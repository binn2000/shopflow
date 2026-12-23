<?php

namespace App\Filament\Resources\StockConflicts;

use App\Actions\Storefront\ResolveStockConflict;
use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\StockConflicts\Pages\ListStockConflicts;
use App\Filament\Support\StoreScope;
use App\Models\StockConflict;
use App\Models\User;
use App\Storefront\StockConflicts as Finder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Goods promised or sold that the shelf does not cover (mostly after offline sales).
 *
 * @extends resource<StockConflict>
 */
class StockConflictResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = StockConflict::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('store.name')->label(__('Store')),
                TextColumn::make('variant.sku')->label('SKU'),
                TextColumn::make('type')->label(__('Type'))->formatStateUsing(fn (string $state) => __(self::typeLabel($state))),
                TextColumn::make('order.code')->label(__('Sale'))->placeholder('—'),
                TextColumn::make('onlineOrder.code')->label(__('Online order'))->placeholder('—'),
                TextColumn::make('shortage')->label(__('Short when found')),
                TextColumn::make('short_now')->label(__('Short now'))
                    ->state(fn (StockConflict $record) => app(Finder::class)->shortage($record->store_id, $record->product_variant_id)),
                TextColumn::make('resolved_at')->label(__('Resolved at'))->dateTime()->placeholder('—'),
                TextColumn::make('resolution_note')->label(__('Note'))->placeholder('—')->wrap(),
            ])
            ->filters([
                TernaryFilter::make('resolved_at')->label(__('Resolved'))->nullable()->default(false),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('resolve')
                    ->label(__('Resolve'))
                    ->icon('heroicon-o-check-circle')
                    ->modalDescription(__('First make the shelf cover what is promised: count or receive stock, or cancel a web order.'))
                    ->visible(fn (StockConflict $record) => $record->resolved_at === null && self::user()->can('resolve', $record))
                    ->schema([Textarea::make('note')->label(__('What was done'))->required()->maxLength(500)])
                    ->action(function (StockConflict $record, array $data, Action $action) {
                        try {
                            app(ResolveStockConflict::class)->execute($record, self::user(), $data['note']);
                        } catch (ConflictHttpException $e) {
                            Notification::make()->danger()->title(__($e->getMessage()))->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title(__('Conflict resolved'))->send();
                    }),
            ]);
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'offline_oversold' => 'Offline sale: stock below zero',
            'offline_took_held' => 'Offline sale took held goods',
            default => 'Late transfer: goods already gone',
        };
    }

    /** @return Builder<StockConflict> */
    public static function getEloquentQuery(): Builder
    {
        return StoreScope::apply(parent::getEloquentQuery(), 'store_id')
            ->with(['store', 'variant', 'order', 'onlineOrder']);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockConflicts::route('/')];
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
