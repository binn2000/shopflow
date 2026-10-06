<?php

namespace App\Filament\Resources\Stores\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StoresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('address')->toggleable(),
                TextColumn::make('phone')->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('users_count')->counts('users')->label('Staff'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()]);
    }
}
