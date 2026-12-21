@php use App\Support\Money; @endphp
<x-filament-panels::page>
    <x-report-stat :label="__('Total owed to suppliers')" :value="Money::format($totalOwed)" />
    <x-filament::section>
        @if (count($rows) === 0)
            <span class="fi-section-header-description">{{ __('No goods have been received from suppliers yet.') }}</span>
        @else
            <table class="fi-ta-table" style="width:100%" data-testid="payables-table">
                <thead>
                <tr>
                    <th style="text-align:left">{{ __('Supplier') }}</th>
                    <th style="text-align:right">{{ __('Received') }}</th>
                    <th style="text-align:right">{{ __('Returned') }}</th>
                    <th style="text-align:right">{{ __('Paid') }}</th>
                    <th style="text-align:right">{{ __('Owed') }}</th>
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
                                <x-filament::button size="xs" wire:click="mountAction('pay', { supplier: {{ $r['supplier']['id'] }} })">{{ __('Pay') }}</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
    @if ($payments->isNotEmpty())
        <x-filament::section :heading="__('Recent payments')">
            <table class="fi-ta-table" style="width:100%" data-testid="payments-table">
                <thead>
                <tr>
                    <th style="text-align:left">{{ __('Payment') }}</th>
                    <th style="text-align:left">{{ __('Supplier') }}</th>
                    <th style="text-align:left">{{ __('Paid') }}</th>
                    <th style="text-align:right">{{ __('Amount') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($payments as $p)
                    <tr @if ($p->isVoided()) style="text-decoration:line-through; opacity:.6" @endif>
                        <td>{{ $p->code }} · {{ $p->method->value === 'cash' ? __('Cash') : __('Bank transfer') }}@if ($p->reference) ({{ $p->reference }})@endif</td>
                        <td>{{ $p->supplier?->name }}</td>
                        <td>{{ $p->paid_at->format('d/m/Y') }}</td>
                        <td style="text-align:right">{{ Money::format($p->amount) }}</td>
                        <td style="text-align:right; text-decoration:none">
                            @if ($p->isVoided())
                                <span class="fi-section-header-description">{{ __('Voided: :reason', ['reason' => $p->void_reason]) }}</span>
                            @elseif ($canPay)
                                <x-filament::button size="xs" color="gray" wire:click="mountAction('editPayment', { payment: {{ $p->id }} })">{{ __('Edit') }}</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="mountAction('voidPayment', { payment: {{ $p->id }} })">{{ __('Void') }}</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
    <x-filament-actions::modals />
</x-filament-panels::page>
