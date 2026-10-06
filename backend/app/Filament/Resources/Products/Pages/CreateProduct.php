<?php

namespace App\Filament\Resources\Products\Pages;

use App\Actions\Products\CreateProduct as CreateProductAction;
use App\Filament\Resources\Products\ProductResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /**
     * Same action as the API: product + default variant in one transaction.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(CreateProductAction::class)->execute((int) Filament::getTenant()?->getKey(), $data);
    }
}
