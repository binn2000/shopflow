<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\StoreScope;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Purchase history of a customer (ADR-027): their orders in the stores the signed-in user may see,
 * read-only. The order page has the receipt, returns and cancel.
 */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Purchase history';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('orders.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => StoreScope::apply($query, 'store_id')->withSum('returns', 'refund_amount'))
            ->columns([
                TextColumn::make('code'),
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('total')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('returns_sum_refund_amount')->label('Returned')
                    ->formatStateUsing(fn ($state) => $state ? Money::format((int) $state) : '—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => __(ucfirst($state->value)))
                    ->color(fn (OrderStatus $state) => $state === OrderStatus::Completed ? 'success' : 'gray'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make()->url(fn ($record) => OrderResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
