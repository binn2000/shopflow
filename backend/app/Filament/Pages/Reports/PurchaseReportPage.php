<?php

namespace App\Filament\Pages\Reports;

use App\Models\Store;
use App\Reports\PurchaseReport;
use App\Reports\ReportPeriod;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class PurchaseReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Purchases report';

    protected static ?string $title = 'Purchases report';

    protected static ?string $slug = 'reports/purchases';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.reports.purchases';

    protected function build(Store $store, ?ReportPeriod $period): array
    {
        return PurchaseReport::build($store, $period);
    }
}
