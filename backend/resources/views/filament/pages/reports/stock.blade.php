@php
    use App\Support\Money;
    $s = $report['summary'] ?? null;
@endphp
<x-filament-panels::page>
    <x-report-filters :page="$this" />
    @if ($s)
        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fit,minmax(200px,1fr));" data-testid="stock-summary">
            <x-report-stat label="Stock value at cost" :value="Money::format($s['value_at_cost'])" :note="$s['units'].' units · '.$s['variants_count'].' variants'.($s['cost_missing_count'] > 0 ? ' · '.$s['cost_missing_count'].' without cost' : '')" />
            <x-report-stat label="Out of stock" :value="(string) $s['out_of_stock_count']" />
            <x-report-stat label="Low on stock" :value="(string) $s['low_stock_count']" />
        </div>
        <x-filament::section heading="Low stock">
            @if (count($report['low_stock']) === 0)
                <span class="fi-section-header-description">Nothing is running low.</span>
            @else
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">Product</th><th style="text-align:left">SKU</th><th style="text-align:right">In stock</th><th style="text-align:right">Alert at</th></tr></thead>
                    <tbody>
                    @foreach ($report['low_stock'] as $r)
                        <tr><td>{{ $r['product_name'] }}@if ($r['variant_name'] !== 'Default') · {{ $r['variant_name'] }}@endif</td><td>{{ $r['sku'] }}</td><td style="text-align:right">{{ $r['quantity'] }}</td><td style="text-align:right">{{ $r['low_stock_threshold'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
