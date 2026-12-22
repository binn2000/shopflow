<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Rules\Barcode;
use App\Support\Money;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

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
            Section::make(__('Product'))->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(200),
                // Default variant fields (ADR-014): stored on product_variants via Create/UpdateProduct.
                TextInput::make('sku')
                    ->label('SKU (default variant)')
                    ->required()
                    ->maxLength(64)
                    ->regex('/^[A-Za-z0-9._\-]+$/')
                    // Explicit company filter (variants have no tenant scope); includes soft-deleted SKUs.
                    ->rule(fn (?Product $record) => Rule::unique('product_variants', 'sku')
                        ->where('company_id', Filament::getTenant()?->getKey())
                        ->ignore($record?->defaultVariant?->id)),
                TextInput::make('barcode')
                    ->label('Barcode (default variant)')
                    ->maxLength(64)
                    ->rule(new Barcode)
                    ->rule(fn (?Product $record) => Rule::unique('product_variants', 'barcode')
                        ->where('company_id', Filament::getTenant()?->getKey())
                        ->ignore($record?->defaultVariant?->id)),
                $money('price')->label('Price (default variant)')->required(),
                $money('cost_price')->label('Cost price (default variant)'),
                Select::make('vat_rate')
                    ->label('VAT (included in price)')
                    ->options(collect(config('pos.vat_rates'))->mapWithKeys(fn (int $r) => [$r => "{$r}%"]))
                    ->default(10)
                    ->required(),
                $lookup('category', Category::class),
                $lookup('brand', Brand::class),
                $lookup('unit', Unit::class),
                Textarea::make('description')->maxLength(5000)->columnSpanFull(),
                // Stored privately; the shop serves it through ShopController::image.
                FileUpload::make('image_path')
                    ->label(__('Product picture'))
                    ->helperText(__('Shown in the online shop. JPG, PNG or WebP, at most 2 MB.'))
                    ->image()
                    ->disk('local')
                    ->directory(fn () => 'products/'.Filament::getTenant()?->getKey())
                    ->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(2048)
                    ->columnSpanFull(),
                Toggle::make('track_inventory')->default(true),
                Toggle::make('is_active')->default(true),
            ]),
        ]);
    }
}
