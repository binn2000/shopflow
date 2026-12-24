@php
    use App\Support\Money;
    $s = $report['summary'] ?? null;
@endphp
<x-filament-panels::page>
    <x-report-filters :page="$this" />
    @if ($error)
        <x-filament::section><span style="color:#dc2626">{{ $error }}</span></x-filament::section>
    @elseif ($s)
        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fit,minmax(200px,1fr));" data-testid="sales-summary">
            <x-report-stat :label="__('Revenue')" :value="Money::format($s['revenue'])" :note="__(':count orders · average :amount', ['count' => $s['orders_count'], 'amount' => Money::format($s['average_order_value'])])" />
            <x-report-stat :label="__('Net revenue (excl. VAT)')" :value="Money::format($s['net_revenue'])" :note="__('VAT :amount', ['amount' => Money::format($s['vat'])])" />
            <x-report-stat :label="__('Gross profit')" :value="Money::format($s['gross_profit'])" :note="__('Cost :amount', ['amount' => Money::format($s['cost'])]).($s['cost_missing_lines'] > 0 ? ' · '.__(':count lines without cost', ['count' => $s['cost_missing_lines']]) : '')" />
            <x-report-stat :label="__('Discounts given')" :value="Money::format($s['discounts'])" :note="__(':count units sold', ['count' => $s['units_sold']])" />
            <x-report-stat :label="__('Delivery fees')" :value="Money::format($s['delivery_fees'])" :note="__('Web orders; not part of revenue')" />
            <x-report-stat :label="__('Returned by customers')" :value="Money::format($s['returns_amount'])" :note="__(':count returns · revenue after returns :amount', ['count' => $s['returns_count'], 'amount' => Money::format($s['revenue_after_returns'])])" />
            <x-report-stat :label="__('Cancelled orders')" :value="Money::format($s['cancelled_amount'])" :note="__(':count orders', ['count' => $s['cancelled_count']])" />
        </div>

        <x-filament::section :heading="__('By day')">
            <table class="fi-ta-table" style="width:100%">
                <thead><tr><th style="text-align:left">{{ __('Date') }}</th><th style="text-align:right">{{ __('Orders') }}</th><th style="text-align:right">{{ __('Revenue') }}</th><th style="text-align:right">{{ __('Net revenue') }}</th></tr></thead>
                <tbody>
                @foreach ($report['by_day'] as $d)
                    <tr><td>{{ $d['date'] }}</td><td style="text-align:right">{{ $d['orders_count'] }}</td><td style="text-align:right">{{ Money::format($d['revenue']) }}</td><td style="text-align:right">{{ Money::format($d['net_revenue']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section :heading="__('Best sellers')">
            @if (count($report['top_products']) === 0)
                <span class="fi-section-header-description">{{ __('No sales in this period.') }}</span>
            @else
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">{{ __('Product') }}</th><th style="text-align:left">{{ __('SKU') }}</th><th style="text-align:right">{{ __('Qty') }}</th><th style="text-align:right">{{ __('Revenue') }}</th><th style="text-align:right">{{ __('Gross profit') }}</th></tr></thead>
                    <tbody>
                    @foreach ($report['top_products'] as $p)
                        <tr><td>{{ $p['product_name'] }}@if ($p['variant_name'] !== 'Default') · {{ $p['variant_name'] }}@endif</td><td>{{ $p['sku'] }}</td><td style="text-align:right">{{ $p['quantity'] }}</td><td style="text-align:right">{{ Money::format($p['revenue']) }}</td><td style="text-align:right">{{ Money::format($p['gross_profit']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>

        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fit,minmax(320px,1fr));">
            <x-filament::section :heading="__('By cashier')">
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">{{ __('Cashier') }}</th><th style="text-align:right">{{ __('Orders') }}</th><th style="text-align:right">{{ __('Revenue') }}</th></tr></thead>
                    <tbody>
                    @foreach ($report['by_cashier'] as $c)
                        <tr><td>{{ $c['cashier']['name'] }}</td><td style="text-align:right">{{ $c['orders_count'] }}</td><td style="text-align:right">{{ Money::format($c['revenue']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>
            <x-filament::section :heading="__('Payments received')">
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">{{ __('Method') }}</th><th style="text-align:right">{{ __('Payments') }}</th><th style="text-align:right">{{ __('Amount') }}</th></tr></thead>
                    <tbody>
                    @foreach ($report['payments'] as $p)
                        <tr><td>{{ __(['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card'][$p['method']] ?? $p['method']) }}</td><td style="text-align:right">{{ $p['count'] }}</td><td style="text-align:right">{{ Money::format($p['amount']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
