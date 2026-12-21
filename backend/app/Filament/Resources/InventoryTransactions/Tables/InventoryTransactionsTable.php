<?php

namespace App\Filament\Resources\InventoryTransactions\Tables;

use App\Enums\InventoryTransactionType;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InventoryTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Stock and orders change from other screens (sales, receipts): the list reloads itself (ADR-028).
            ->poll(config('filament.broadcasting.echo') === null ? '15s' : '60s')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('variant.product.name')->label('Product')->searchable(),
                TextColumn::make('variant.sku')->label('SKU')->searchable(),
                TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (InventoryTransactionType $state) => __(str_replace('_', ' ', $state->value)))
                    ->color(fn (InventoryTransactionType $state) => $state->direction() > 0 ? 'success' : 'danger'),
                TextColumn::make('quantity_change')->label('Change')->alignEnd()
                    ->formatStateUsing(fn (int $state) => $state > 0 ? "+{$state}" : (string) $state),
                TextColumn::make('quantity_after')->label('Balance')->alignEnd(),
                TextColumn::make('user.name')->label('By')->toggleable(),
                TextColumn::make('note')->limit(40)->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('store')->relationship('store', 'name')->preload(),
                SelectFilter::make('type')->options(collect(InventoryTransactionType::cases())
                    ->mapWithKeys(fn (InventoryTransactionType $t) => [$t->value => __(str_replace('_', ' ', $t->value))])
                    ->all()),
            ]);
        // Append-only ledger: no actions.
    }
}
