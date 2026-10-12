@php
    use App\Support\Money;
    $s = $report['summary'] ?? null;
@endphp
<x-filament-panels::page>
    <x-report-filters :page="$this" />
    @if ($error)
        <x-filament::section><span style="color:#dc2626">{{ $error }}</span></x-filament::section>
    @elseif ($s)
        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fit,minmax(200px,1fr));" data-testid="purchases-summary">
            <x-report-stat label="Received in the period" :value="Money::format($s['received_total'])" :note="$s['receipts_count'].' goods receipts'" />
            <x-report-stat label="Still expected (now)" :value="Money::format($s['outstanding_amount'])" :note="$s['open_orders_count'].' open orders'" />
        </div>
        <x-filament::section heading="By supplier">
            @if (count($report['by_supplier']) === 0)
                <span class="fi-section-header-description">Nothing was received in this period.</span>
            @else
                <table class="fi-ta-table" style="width:100%">
                    <thead><tr><th style="text-align:left">Supplier</th><th style="text-align:right">Receipts</th><th style="text-align:right">Total</th></tr></thead>
                    <tbody>
                    @foreach ($report['by_supplier'] as $r)
                        <tr><td>{{ $r['supplier']['name'] }}</td><td style="text-align:right">{{ $r['receipts_count'] }}</td><td style="text-align:right">{{ Money::format($r['total']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
