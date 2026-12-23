<div style="font-family: sans-serif; max-width: 480px; color: #171717;">
    <h2 style="font-size: 18px;">{{ $headline }}</h2>
    <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
        @foreach ($order->items as $item)
            <tr>
                <td style="padding: 4px 0;">{{ $item->product_name }} × {{ $item->quantity }}</td>
                <td style="padding: 4px 0; text-align: right;">{{ \App\Support\Money::format($item->total) }}</td>
            </tr>
        @endforeach
        @if ($order->delivery_fee > 0)
            <tr>
                <td style="padding: 4px 0;">{{ __('Delivery fee') }}</td>
                <td style="padding: 4px 0; text-align: right;">{{ \App\Support\Money::format($order->delivery_fee) }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding: 8px 0; border-top: 1px solid #ddd;"><strong>{{ __('Total') }}</strong></td>
            <td style="padding: 8px 0; border-top: 1px solid #ddd; text-align: right;"><strong>{{ \App\Support\Money::format($order->amountDue()) }}</strong></td>
        </tr>
    </table>
    <p style="font-size: 14px;"><a href="{{ route('shop.order', $order->uuid) }}">{{ __('See your order') }}</a></p>
</div>
