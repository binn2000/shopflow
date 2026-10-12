@php use App\Support\Money; @endphp
<x-filament-panels::page>
    <x-report-stat label="Total owed to suppliers" :value="Money::format($totalOwed)" />
    <x-filament::section>
        @if (count($rows) === 0)
            <span class="fi-section-header-description">No goods have been received from suppliers yet.</span>
        @else
            <table class="fi-ta-table" style="width:100%" data-testid="payables-table">
                <thead>
                <tr>
                    <th style="text-align:left">Supplier</th>
                    <th style="text-align:right">Received</th>
                    <th style="text-align:right">Returned</th>
                    <th style="text-align:right">Paid</th>
                    <th style="text-align:right">Owed</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td>{{ $r['supplier']['name'] }}</td>
                        <td style="text-align:right">{{ Money::format($r['received']) }}</td>
                        <td style="text-align:right">{{ Money::format($r['returned']) }}</td>
                        <td style="text-align:right">{{ Money::format($r['paid']) }}</td>
                        <td style="text-align:right"><strong>{{ Money::format($r['balance']) }}</strong></td>
                        <td style="text-align:right">
                            @if ($canPay && $r['balance'] > 0)
                                <x-filament::button size="xs" wire:click="mountAction('pay', { supplier: {{ $r['supplier']['id'] }} })">Pay</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-panels::page>
