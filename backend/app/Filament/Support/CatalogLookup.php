<?php

namespace App\Filament\Support;

use App\Actions\Catalog\DeleteCatalogLookup;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Shared admin form/table for simple catalog lookups (categories, brands, units).
 * Same rules as the API: name unique per company (tenant), delete blocked when in use.
 */
final class CatalogLookup
{
    public static function form(Schema $schema, bool $withSortOrder = false): Schema
    {
        return $schema->components(array_values(array_filter([
            TextInput::make('name')
                ->required()
                ->maxLength(120)
                ->scopedUnique(), // tenant-scoped (company), ignores the edited record
            Textarea::make('description')->maxLength(500)->columnSpanFull(),
            $withSortOrder
                ? TextInput::make('sort_order')->integer()->minValue(0)->maxValue(65535)->default(0)
                : null,
            Toggle::make('is_active')->default(true),
        ])));
    }

    public static function table(Table $table, string $label, bool $withSortOrder = false): Table
    {
        return $table
            ->columns(array_values(array_filter([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('description')->limit(60)->toggleable(),
                $withSortOrder ? TextColumn::make('sort_order')->sortable() : null,
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('products_count')->counts('products')->label('Products')->sortable(),
                TextColumn::make('updated_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])))
            ->defaultSort($withSortOrder ? 'sort_order' : 'name')
            ->filters([TernaryFilter::make('is_active')->label('Active')])
            ->recordActions([
                EditAction::make(),
                self::deleteAction($label),
            ]);
        // No bulk delete: each delete must go through the in-use check.
    }

    public static function deleteAction(string $label): DeleteAction
    {
        return DeleteAction::make()->action(function (DeleteAction $action, Category|Brand|Unit $record) use ($label): void {
            try {
                app(DeleteCatalogLookup::class)->execute($record, $label);
            } catch (ConflictHttpException $e) {
                $action->failureNotificationTitle($e->getMessage());
                $action->failure();

                return;
            }
            $action->success();
        });
    }
}
