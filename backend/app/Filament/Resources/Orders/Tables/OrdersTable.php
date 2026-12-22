<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderStatus;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('customer.name')->label('Customer')->placeholder(__('Walk-in'))->searchable(),
                TextColumn::make('cashier.name')->label('Cashier')->toggleable(),
                TextColumn::make('total')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => __(ucfirst($state->value)))
                    ->color(fn (OrderStatus $state) => $state === OrderStatus::Completed ? 'success' : 'gray'),
                IconColumn::make('needs_review')->label(__('Needs review'))->boolean()
                    ->trueIcon('heroicon-o-flag')->trueColor('warning')->falseIcon('heroicon-o-minus')->falseColor('gray'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(OrderStatus::cases())
                    ->mapWithKeys(fn (OrderStatus $s) => [$s->value => __(ucfirst($s->value))])->all()),
                SelectFilter::make('store')->relationship('store', 'name'),
                TernaryFilter::make('needs_review')->label(__('Needs review')),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
