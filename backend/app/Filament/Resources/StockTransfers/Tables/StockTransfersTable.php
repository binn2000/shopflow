<?php

namespace App\Filament\Resources\StockTransfers\Tables;

use App\Enums\StockTransferStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StockTransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('sent_at')->dateTime()->sortable(),
                TextColumn::make('fromStore.name')->label('From'),
                TextColumn::make('toStore.name')->label('To'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (StockTransferStatus $state) => __(str_replace('_', ' ', $state->value)))
                    ->color(fn (StockTransferStatus $state) => match ($state) {
                        StockTransferStatus::InTransit => 'warning',
                        StockTransferStatus::Received => 'success',
                        StockTransferStatus::Cancelled => 'gray',
                    }),
                TextColumn::make('items_count')->counts('items')->label('Lines'),
                TextColumn::make('sender.name')->label('Sent by')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(StockTransferStatus::cases())
                    ->mapWithKeys(fn (StockTransferStatus $s) => [$s->value => __(str_replace('_', ' ', $s->value))])->all()),
                SelectFilter::make('fromStore')->relationship('fromStore', 'name')->label('From'),
                SelectFilter::make('toStore')->relationship('toStore', 'name')->label('To'),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
