<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Resources\Pages\ViewRecord;

/** Read-only: adjustments cannot be edited. */
class ViewStockAdjustment extends ViewRecord
{
    protected static string $resource = StockAdjustmentResource::class;
}
