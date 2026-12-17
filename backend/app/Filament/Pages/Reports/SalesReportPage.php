<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Concerns\RefreshesLive;
use App\Models\Store;
use App\Reports\ReportPeriod;
use App\Reports\SalesReport;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class SalesReportPage extends ReportPage
{
    use RefreshesLive;

    protected function listensToSales(): bool
    {
        return true;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Sales report';

    protected static ?string $title = 'Sales report';

    protected static ?string $slug = 'reports/sales';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.reports.sales';

    protected function build(Store $store, ?ReportPeriod $period): array
    {
        return SalesReport::build($store, $period);
    }
}
