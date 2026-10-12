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
            <x-report-stat label="Revenue" :value="Money::format($s['revenue'])" :note="$s['orders_count'].' orders · average '.Money::format($s['average_order_value'])" />
            <x-report-stat label="Net revenue (excl. VAT)" :value="Money::format($s['net_revenue'])" :note="'VAT '.Money::format($s['vat'])" />
            <x-report-stat label="Gross profit" :value="Money::format($s['gross_profit'])" :note="'Cost '.Money::format($s['cost']).($s['cost_missing_lines'] > 0 ? ' · '.$s['cost_missing_lines'].' lines without cost' : '')" />
            <x-report-stat label="Discounts given" :value="Money::format($s['discounts'])" :note="$s['units_sold'].' units sold'" />
            <x-report-stat label="Returned by customers" :value="Money::format($s['returns_amount'])" :note="$s['returns_count'].' returns · revenue after returns '.Money::format($s['revenue_after_returns'])" />
            <x-report-stat label="Cancelled orders" :value="Money::format($s['cancelled_amount'])" :note="$s['cancelled_count'].' orders'" />
        </div>

        <x-filament::section heading="By day">
            <table class="fi-ta-table" style="width:100%">
                <thead><tr><th style="text-align:left">Date</th><th style="text-align:right">Orders</th><th style="text-align:right">Revenue</th><th style="text-align:right">Net revenue</th></tr></thead>
                <tbody>
                @foreach ($report['by_day'] as $d)
                    <tr><td>{{ $d['date'] }}</td><td style="text-align:right">{{ $d['orders_count'] }}</td><td style="text-align:right">{{ Money::format($d['revenue']) }}</td><td style="text-align:right">{{ Money::format($d['net_revenue']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section heading="Best sellers">
            @if (count($report['top_products']) === 0)
                <span class="fi-section-header-description">No sales in this period.</span>
            @else
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">Product</th><th style="text-align:left">SKU</th><th style="text-align:right">Qty</th><th style="text-align:right">Revenue</th><th style="text-align:right">Gross profit</th></tr></thead>
                    <tbody>
                    @foreach ($report['top_products'] as $p)
                        <tr><td>{{ $p['product_name'] }}@if ($p['variant_name'] !== 'Default') · {{ $p['variant_name'] }}@endif</td><td>{{ $p['sku'] }}</td><td style="text-align:right">{{ $p['quantity'] }}</td><td style="text-align:right">{{ Money::format($p['revenue']) }}</td><td style="text-align:right">{{ Money::format($p['gross_profit']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>

        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fit,minmax(320px,1fr));">
            <x-filament::section heading="By cashier">
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">Cashier</th><th style="text-align:right">Orders</th><th style="text-align:right">Revenue</th></tr></thead>
                    <tbody>
                    @foreach ($report['by_cashier'] as $c)
                        <tr><td>{{ $c['cashier']['name'] }}</td><td style="text-align:right">{{ $c['orders_count'] }}</td><td style="text-align:right">{{ Money::format($c['revenue']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>
            <x-filament::section heading="Payments received">
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">Method</th><th style="text-align:right">Payments</th><th style="text-align:right">Amount</th></tr></thead>
                    <tbody>
                    @foreach ($report['payments'] as $p)
                        <tr><td>{{ ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card'][$p['method']] ?? $p['method'] }}</td><td style="text-align:right">{{ $p['count'] }}</td><td style="text-align:right">{{ Money::format($p['amount']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
