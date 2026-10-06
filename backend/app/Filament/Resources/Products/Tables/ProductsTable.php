<?php

namespace App\Filament\Resources\Products\Tables;

use App\Support\Money;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('defaultVariant.sku')->label('SKU')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas(
                        'variants',
                        fn (Builder $v) => $v->where(fn (Builder $w) => $w
                            ->where('sku', 'like', '%'.addcslashes($search, '%_\\').'%')
                            ->orWhere('barcode', $search)),
                    )),
                TextColumn::make('defaultVariant.price')->label('Price')->alignEnd()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->scopes(['orderByDefaultPrice' => [$direction]]))
                    ->formatStateUsing(fn (?int $state) => Money::format($state)),
                TextColumn::make('defaultVariant.cost_price')->label('Cost')->alignEnd()->formatStateUsing(fn (?int $state) => Money::format($state))->toggleable(),
                TextColumn::make('variants_count')->counts('variants')->label('Variants')->toggleable(),
                TextColumn::make('category.name')->label('Category')->sortable()->toggleable(),
                TextColumn::make('brand.name')->label('Brand')->toggleable(),
                TextColumn::make('unit.name')->label('Unit')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('updated_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('category')->relationship('category', 'name')->preload(),
                SelectFilter::make('brand')->relationship('brand', 'name')->preload(),
                TernaryFilter::make('is_active')->label('Active'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(), // soft delete
                RestoreAction::make(),
            ]);
        // No force delete: products are kept for order/inventory history.
    }
}
