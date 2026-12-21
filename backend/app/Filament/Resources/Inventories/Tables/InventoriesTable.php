<?php

namespace App\Filament\Resources\Inventories\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InventoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Stock and orders change from other screens (sales, receipts): the list reloads itself (ADR-028).
            ->poll(config('filament.broadcasting.echo') === null ? '15s' : '60s')
            ->columns([
                TextColumn::make('store.name')->label('Store')->sortable(),
                TextColumn::make('variant.product.name')->label('Product')->searchable(),
                TextColumn::make('variant.name')->label('Variant'),
                TextColumn::make('variant.sku')->label('SKU')->searchable(),
                TextColumn::make('quantity')->sortable()->alignEnd()
                    ->color(fn ($record) => $record->isLow() ? 'danger' : null)
                    ->weight('bold'),
                TextColumn::make('low_stock_threshold')->label('Low at')->alignEnd()->placeholder(__('—')),
                TextColumn::make('updated_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('quantity')
            ->filters([
                SelectFilter::make('store')->relationship('store', 'name')->preload(),
                Filter::make('low')->label('Low stock')->query(fn (Builder $q) => $q
                    ->whereNotNull('low_stock_threshold')
                    ->whereColumn('quantity', '<=', 'low_stock_threshold')),
                Filter::make('out')->label('Out of stock')->query(fn (Builder $q) => $q->where('quantity', 0)),
            ]);
        // No actions: stock changes only through InventoryService (adjustments in TASK-011).
    }
}
