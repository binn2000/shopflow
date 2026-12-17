<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Concerns\RefreshesLive;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    use RefreshesLive;

    protected function listensToSales(): bool
    {
        return true;
    }

    protected static string $resource = OrderResource::class;
}
