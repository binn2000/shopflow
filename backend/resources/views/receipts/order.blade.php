<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Receipt') }} {{ $order->code }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 16px; font: 13px/1.4 ui-monospace, SFMono-Regular, Menlo, monospace; background: #f3f4f6; color: #111; }
        .receipt { width: 80mm; max-width: 100%; margin: 0 auto; padding: 12px; background: #fff; }
        h1 { margin: 0; font-size: 16px; text-align: center; }
        .center { text-align: center; }
        .muted { color: #555; }
        hr { border: 0; border-top: 1px dashed #888; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        td.num { text-align: right; white-space: nowrap; padding-left: 8px; }
        .total td { font-weight: 700; font-size: 15px; }
        .cancelled { margin: 6px 0; padding: 4px; border: 1px solid #111; text-align: center; font-weight: 700; }
        .actions { text-align: center; margin-top: 12px; }
        button { font: inherit; padding: 6px 14px; cursor: pointer; }
        @media print {
            body { background: #fff; padding: 0; }
            .receipt { width: auto; padding: 0; }
            .actions { display: none; }
            @page { margin: 4mm; }
        }
    </style>
</head>
<body>
@php
    $vnd = fn (int $v) => number_format($v, 0, ',', '.').' ₫';
    $local = $order->created_at->copy()->setTimezone(config('reports.timezone'));
    $methods = ['cash' => __('Cash'), 'bank_transfer' => __('Bank transfer'), 'card' => __('Card')];
@endphp
<div class="receipt">
    <h1>{{ $order->store->name }}</h1>
    @if ($order->store->address)<div class="center muted">{{ $order->store->address }}</div>@endif
    @if ($order->store->phone)<div class="center muted">{{ __('Tel') }} {{ $order->store->phone }}</div>@endif
    <hr>
    <div>{{ __('Receipt') }}: <strong>{{ $order->code }}</strong></div>
    <div>{{ $local->format('d/m/Y H:i') }}</div>
    <div>{{ __('Cashier') }}: {{ $order->cashier?->name ?? '—' }}</div>
    @if ($order->customer)<div>{{ __('Customer') }}: {{ $order->customer->name }}@if ($order->customer->phone) · {{ $order->customer->phone }}@endif</div>@endif
    @if ($order->status->value === 'cancelled')<div class="cancelled">{{ __('CANCELLED') }}</div>@endif
    <hr>
    <table>
        @foreach ($order->items as $item)
            <tr>
                <td colspan="2">{{ $item->product_name }}@if ($item->variant_name !== 'Default') · {{ $item->variant_name }}@endif</td>
            </tr>
            <tr>
                <td class="muted">{{ $item->quantity }} × {{ $vnd($item->unit_price) }}</td>
                <td class="num">{{ $vnd($item->gross) }}</td>
            </tr>
            @if ($item->line_discount > 0)
                <tr><td class="muted">{{ __('Line discount') }}</td><td class="num">−{{ $vnd($item->line_discount) }}</td></tr>
            @endif
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>{{ __('Subtotal') }}</td><td class="num">{{ $vnd($order->gross_total) }}</td></tr>
        @if ($order->line_discount_total + $order->order_discount > 0)
            <tr><td>{{ __('Discounts') }}</td><td class="num">−{{ $vnd($order->line_discount_total + $order->order_discount) }}</td></tr>
        @endif
        <tr class="total"><td>{{ __('TOTAL') }}</td><td class="num">{{ $vnd($order->total) }}</td></tr>
        <tr class="muted"><td>{{ __('incl. VAT') }}</td><td class="num">{{ $vnd($order->vat_total) }}</td></tr>
        @if ($order->onlineOrder?->delivery_fee > 0)
            <tr><td>{{ __('Delivery fee') }}</td><td class="num">{{ $vnd($order->onlineOrder->delivery_fee) }}</td></tr>
            <tr class="total"><td>{{ __('Total with delivery') }}</td><td class="num">{{ $vnd($order->total + $order->onlineOrder->delivery_fee) }}</td></tr>
        @endif
    </table>
    <hr>
    <table>
        @foreach ($order->payments as $payment)
            <tr>
                <td>{{ $methods[$payment->method->value] ?? $payment->method->value }}@if ($payment->reference) <span class="muted">({{ $payment->reference }})</span>@endif</td>
                <td class="num">{{ $vnd($payment->tendered) }}</td>
            </tr>
        @endforeach
        @if ($order->change_due > 0)
            <tr><td>{{ __('Change due') }}</td><td class="num">{{ $vnd($order->change_due) }}</td></tr>
        @endif
    </table>
    @if ($order->returns->isNotEmpty())
        <hr>
        <div>{{ __('Returned') }}:</div>
        <table>
            @foreach ($order->returns as $return)
                <tr><td>{{ $return->code }}</td><td class="num">−{{ $vnd($return->refund_amount) }}</td></tr>
            @endforeach
        </table>
    @endif
    <hr>
    <div class="center">{{ __('Thank you!') }}</div>
    <div class="actions"><button onclick="window.print()">{{ __('Print') }}</button></div>
</div>
</body>
</html>
