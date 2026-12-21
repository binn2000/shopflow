<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\Store;
use App\Models\User;
use App\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Base of the report pages in the admin (ADR-022, reports.view): a store and, for period reports, a
 * range of local days. The numbers come from the same App\Reports classes as the API — nothing is
 * calculated here — so the admin and the app can never disagree.
 */
abstract class ReportPage extends Page
{
    use TranslatesPageLabels;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    /** Whether the page has a date range (the stock report is a snapshot). */
    protected static bool $hasPeriod = true;

    public ?int $storeId = null;

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $today = ReportPeriod::today();
        $this->from = $today->subDays(6)->toDateString();
        $this->to = $today->toDateString();
        $this->storeId = $this->stores()->first()?->id;
    }

    public function hasPeriod(): bool
    {
        return static::$hasPeriod;
    }

    /** @return Collection<int, Store> the stores of the current company the user may see */
    public function stores(): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->accessibleStores()
            ->when(Filament::getTenant(), fn ($q, $tenant) => $q->where('company_id', $tenant->getKey()))
            ->orderBy('name')
            ->get();
    }

    protected function store(): ?Store
    {
        return $this->storeId === null ? null : $this->stores()->firstWhere('id', $this->storeId);
    }

    /** @return array{0: ?ReportPeriod, 1: ?string} the period or why it is invalid */
    protected function period(): array
    {
        try {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->from, ReportPeriod::timezone());
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->to, ReportPeriod::timezone());
        } catch (Throwable) {
            return [null, __('Choose a valid start and end date.')];
        }
        if ($from === null || $to === null || $to->lt($from)) {
            return [null, __('The end date must not be before the start date.')];
        }
        $max = (int) config('reports.max_period_days');
        if ((int) $from->diffInDays($to) + 1 > $max) {
            return [null, __('A report can cover at most :max days.', ['max' => $max])];
        }

        return [ReportPeriod::between($from, $to), null];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $store = $this->store();
        [$period, $error] = static::$hasPeriod ? $this->period() : [null, null];
        $report = null;
        if ($store !== null && $error === null) {
            $report = $this->build($store, $period);
        }

        return ['report' => $report, 'error' => $error, 'selectedStore' => $store];
    }

    /** @return array<string, mixed> */
    abstract protected function build(Store $store, ?ReportPeriod $period): array;
}
