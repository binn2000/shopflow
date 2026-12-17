<?php

namespace App\Filament\Resources\Inventories\Pages;

use App\Filament\Concerns\RefreshesLive;
use App\Filament\Resources\Inventories\InventoryResource;
use Filament\Resources\Pages\ListRecords;

class ListInventories extends ListRecords
{
    use RefreshesLive;

    protected function listensToStock(): bool
    {
        return true;
    }

    protected static string $resource = InventoryResource::class;
}
