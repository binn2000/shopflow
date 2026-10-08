<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Support\Phone;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->toggleable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('contact_name')->label('Contact')->searchable()->toggleable(),
                TextColumn::make('phone')
                    ->searchable(query: fn (Builder $q, string $search) => $q->where('phone', 'like', '%'.(Phone::normalizeForSearch($search) ?? $search).'%')),
                TextColumn::make('tax_code')->searchable()->toggleable(),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->filters([TernaryFilter::make('is_active')->label('Active'), TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()]);
        // No force delete: purchase orders keep their supplier.
    }
}
