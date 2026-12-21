<?php

namespace App\Filament\Resources\StockAdjustments\Tables;

use App\Enums\StockAdjustmentReason;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StockAdjustmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('reason')->badge()->formatStateUsing(fn (StockAdjustmentReason $state) => __($state->label())),
                TextColumn::make('items_count')->counts('items')->label('Lines'),
                TextColumn::make('user.name')->label('By'),
                TextColumn::make('note')->limit(40)->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('store')->relationship('store', 'name')->preload(),
                SelectFilter::make('reason')->options(collect(StockAdjustmentReason::cases())
                    ->mapWithKeys(fn (StockAdjustmentReason $r) => [$r->value => __($r->label())])->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
