<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use App\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Mirrors the API rules in App\Http\Requests\Products\ProductRules (same limits, tenant-scoped uniqueness/lookups).
 */
class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (string $name) => TextInput::make($name)
            ->integer()
            ->minValue(0)
            ->maxValue(Money::MAX)
            ->suffix('₫');

        // Options come from the current company only (tenant scope); scopedExists re-checks on save.
        $lookup = fn (string $relation, string $model) => Select::make("{$relation}_id")
            ->relationship($relation, 'name')
            ->searchable()
            ->preload()
            ->scopedExists($model, 'id');

        return $schema->components([
            Section::make('Product')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(200),
                TextInput::make('sku')
                    ->label('SKU')
                    ->required()
                    ->maxLength(64)
                    ->regex('/^[A-Za-z0-9._\-]+$/')
                    // Soft-deleted products keep their SKU reserved (same as API + DB unique index).
                    ->scopedUnique(modifyQueryUsing: fn (Builder $query) => $query->withoutGlobalScope(SoftDeletingScope::class)),
                $money('price')->required(),
                $money('cost_price')->label('Cost price'),
                $lookup('category', Category::class),
                $lookup('brand', Brand::class),
                $lookup('unit', Unit::class),
                Textarea::make('description')->maxLength(5000)->columnSpanFull(),
                Toggle::make('track_inventory')->default(true),
                Toggle::make('is_active')->default(true),
            ]),
        ]);
    }
}
