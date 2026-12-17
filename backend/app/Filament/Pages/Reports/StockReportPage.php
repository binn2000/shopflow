<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Concerns\RefreshesLive;
use App\Models\Store;
use App\Reports\ReportPeriod;
use App\Reports\StockReport;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class StockReportPage extends ReportPage
{
    use RefreshesLive;

    protected function listensToStock(): bool
    {
        return true;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $navigationLabel = 'Stock report';

    protected static ?string $title = 'Stock report';

    protected static ?string $slug = 'reports/stock';

    protected static ?int $navigationSort = 3;

    protected static bool $hasPeriod = false;

    protected string $view = 'filament.pages.reports.stock';

    protected function build(Store $store, ?ReportPeriod $period): array
    {
        return StockReport::build($store);
    }
}
