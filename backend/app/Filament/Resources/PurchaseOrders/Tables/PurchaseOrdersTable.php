<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Enums\PurchaseOrderStatus;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Stock and orders change from other screens (sales, receipts): the list reloads itself (ADR-028).
            ->poll(config('filament.broadcasting.echo') === null ? '15s' : '60s')
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('created_at')->date()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('expected_at')->date()->placeholder(__('—'))->sortable(),
                TextColumn::make('total')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (PurchaseOrderStatus $state) => self::label($state))
                    ->color(fn (PurchaseOrderStatus $state) => self::color($state)),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(PurchaseOrderStatus::cases())
                    ->mapWithKeys(fn (PurchaseOrderStatus $s) => [$s->value => self::label($s)])->all()),
                SelectFilter::make('supplier')->relationship('supplier', 'name'),
                SelectFilter::make('store')->relationship('store', 'name'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function label(PurchaseOrderStatus $s): string
    {
        return __(ucfirst(str_replace('_', ' ', $s->value)));
    }

    public static function color(PurchaseOrderStatus $s): string
    {
        return match ($s) {
            PurchaseOrderStatus::Draft => 'gray',
            PurchaseOrderStatus::Ordered => 'info',
            PurchaseOrderStatus::PartiallyReceived => 'warning',
            PurchaseOrderStatus::Received => 'success',
            PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Closed => 'danger',
        };
    }
}
