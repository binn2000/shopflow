<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Concerns\RefreshesLive;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseOrders extends ListRecords
{
    use RefreshesLive;

    protected function listensToStock(): bool
    {
        return true;
    }

    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New purchase order')];
    }
}
