<?php

namespace App\Filament\Resources\Products\Pages;

use App\Actions\Products\UpdateProduct;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        // No force delete: products are kept for order/inventory history.
        return [
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /**
     * Show the default variant's sku/price/cost_price in the product form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();
        $default = $product->defaultVariant;

        return [...$data, ...($default ? Arr::only($default->toArray(), Product::DEFAULT_VARIANT_FIELDS) : [])];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        return app(UpdateProduct::class)->execute($record, $data);
    }
}
