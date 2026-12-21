<?php

namespace App\Filament\Resources\CashShifts\Tables;

use App\Models\CashShift;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CashShiftsTable
{
    public static function configure(Table $table): Table
    {
        $money = fn (?int $state) => $state === null ? '—' : Money::format($state);

        return $table
            ->poll('30s')
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('store.name')->label('Store'),
                TextColumn::make('opener.name')->label('Opened by'),
                TextColumn::make('opened_at')->dateTime()->sortable(),
                TextColumn::make('closed_at')->dateTime()->placeholder(__('Open'))->sortable(),
                TextColumn::make('opening_float')->label('Float')->formatStateUsing($money)->alignEnd(),
                TextColumn::make('expected_cash')->label('Expected')->formatStateUsing($money)->alignEnd(),
                TextColumn::make('counted_cash')->label('Counted')->formatStateUsing($money)->alignEnd(),
                TextColumn::make('difference')
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : ($state > 0 ? '+' : '').Money::format($state))
                    ->color(fn (?int $state) => match (true) {
                        $state === null || $state === 0 => null,
                        $state < 0 => 'danger',
                        default => 'warning',
                    })
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('status')->badge()
                    ->state(fn (CashShift $record) => $record->isOpen() ? 'Open' : 'Closed')
                    ->color(fn (string $state) => $state === 'Open' ? 'success' : 'gray'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('store')->relationship('store', 'name'),
                Filter::make('open')->label('Open now')->query(fn (Builder $q) => $q->whereNull('closed_at')),
                Filter::make('difference')->label('With a difference')->query(fn (Builder $q) => $q->where('difference', '!=', 0)),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
