<?php

namespace App\Filament\Resources\InventoryTransactions\Pages;

use App\Filament\Concerns\RefreshesLive;
use App\Filament\Resources\InventoryTransactions\InventoryTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListInventoryTransactions extends ListRecords
{
    use RefreshesLive;

    protected function listensToStock(): bool
    {
        return true;
    }

    protected static string $resource = InventoryTransactionResource::class;
}
