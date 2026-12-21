<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Actions\Products\ManageVariants;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Rules\Barcode;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Variants of a product (ADR-014). All writes go through ManageVariants, which keeps
 * exactly one active default variant per product.
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    public function form(Schema $schema): Schema
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();
        $money = fn (string $name) => TextInput::make($name)->integer()->minValue(0)->maxValue(Money::MAX)->suffix('₫');

        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('sku')
                ->label('SKU')
                ->required()
                ->maxLength(64)
                ->regex('/^[A-Za-z0-9._\-]+$/')
                // Explicit company filter (variants have no tenant scope); includes soft-deleted SKUs.
                ->rule(fn (?ProductVariant $record) => Rule::unique('product_variants', 'sku')
                    ->where('company_id', $product->company_id)
                    ->ignore($record?->id)),
            TextInput::make('barcode')
                ->maxLength(64)
                ->rule(new Barcode)
                ->rule(fn (?ProductVariant $record) => Rule::unique('product_variants', 'barcode')
                    ->where('company_id', $product->company_id)
                    ->ignore($record?->id)),
            $money('price')->required(),
            $money('cost_price')->label('Cost price'),
            TextInput::make('sort_order')->integer()->minValue(0)->maxValue(65535)->default(0),
            Toggle::make('is_default')->label('Default variant'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('barcode')->searchable()->toggleable(),
                TextColumn::make('price')->alignEnd()->formatStateUsing(fn (?int $state) => Money::format($state)),
                TextColumn::make('cost_price')->label('Cost')->alignEnd()->formatStateUsing(fn (?int $state) => Money::format($state)),
                IconColumn::make('is_default')->boolean()->label('Default'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->headerActions([
                CreateAction::make()->using(fn (array $data, CreateAction $action) => $this->guard(
                    $action,
                    fn () => app(ManageVariants::class)->create($this->ownerProduct(), $this->normalize($data)),
                )),
            ])
            ->recordActions([
                EditAction::make()->using(fn (ProductVariant $record, array $data, EditAction $action) => $this->guard(
                    $action,
                    fn () => app(ManageVariants::class)->update($record, $this->normalize($data)),
                )),
                DeleteAction::make()
                    ->hidden(fn (ProductVariant $record) => $record->is_default)
                    ->action(function (ProductVariant $record, DeleteAction $action) {
                        $this->guard($action, fn () => app(ManageVariants::class)->delete($record));
                        $action->success();
                    }),
            ]);
        // No bulk actions: every change must respect the default-variant invariant.
    }

    private function ownerProduct(): Product
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();

        return $product;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach (['price', 'cost_price', 'sort_order'] as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $data[$key] = (int) $data[$key];
            }
        }
        foreach (['cost_price', 'barcode'] as $key) {
            if (array_key_exists($key, $data) && ($data[$key] ?? '') === '') {
                $data[$key] = null;
            }
        }
        foreach (['is_default', 'is_active'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = (bool) $data[$key];
            }
        }

        return $data;
    }

    /**
     * Business-rule errors from ManageVariants become a danger notification; the modal stays open.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function guard(Action $action, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException|ConflictHttpException $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            Notification::make()->danger()->title(__((string) $message))->send();
            $action->halt();
        }

        return null; // unreachable: halt() throws
    }
}
