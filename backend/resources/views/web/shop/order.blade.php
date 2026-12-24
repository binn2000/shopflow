@extends('web.shop.layout')
@section('title', $order->code)

@section('content')
    @php($status = $order->status)
    <div class="mx-auto max-w-xl overflow-hidden rounded-3xl border border-neutral-200/80 bg-white shadow-xs">
        <div class="border-b border-neutral-100 px-6 py-6 {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'bg-emerald-50/70' : ($status === \App\Enums\OnlineOrderStatus::Pending ? 'bg-neutral-50' : 'bg-rose-50/60') }}">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold tracking-wider uppercase {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'text-emerald-700' : ($status === \App\Enums\OnlineOrderStatus::Pending ? 'text-neutral-500' : 'text-rose-700') }}">
                        @switch($status)
                            @case(\App\Enums\OnlineOrderStatus::Pending) {{ __('Waiting') }} @break
                            @case(\App\Enums\OnlineOrderStatus::Completed) {{ __('Sold') }} @break
                            @default {{ __('Cancelled') }}
                        @endswitch
                    </p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-neutral-900">{{ __('Order :code', ['code' => $order->code]) }}</h1>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'bg-emerald-600 text-white' : ($status === \App\Enums\OnlineOrderStatus::Pending ? 'bg-neutral-900 text-white' : 'bg-rose-600 text-white') }}" aria-hidden="true">
                    @if ($status === \App\Enums\OnlineOrderStatus::Cancelled)
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
                    @else
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" /></svg>
                    @endif
                </span>
            </div>

            <p class="mt-2 text-sm text-neutral-600">
                @switch($status)
                    @case(\App\Enums\OnlineOrderStatus::Pending) {{ $order->paid_at ? __('Transfer received. We are preparing your order.') : ($order->holdsStock() ? __('Received. We will call you to confirm.') : __('This order has expired.')) }} @break
                    @case(\App\Enums\OnlineOrderStatus::Completed) {{ __('This order has been delivered and paid.') }} @break
                    @default {{ __('This order was cancelled.') }}
                @endswitch
            </p>

            @if ($status !== \App\Enums\OnlineOrderStatus::Cancelled)
                <ol class="mt-5 grid grid-cols-3 gap-2 text-xs">
                    <li class="space-y-1.5">
                        <div class="h-1.5 rounded-full bg-emerald-500"></div>
                        <span class="block font-medium text-neutral-900">{{ __('Order received') }}</span>
                    </li>
                    <li class="space-y-1.5">
                        <div class="h-1.5 rounded-full {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'bg-emerald-500' : 'bg-neutral-300' }}"></div>
                        <span class="block {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'font-medium text-neutral-900' : 'text-neutral-500' }}">{{ __('Phone confirmation') }}</span>
                    </li>
                    <li class="space-y-1.5">
                        <div class="h-1.5 rounded-full {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'bg-emerald-500' : 'bg-neutral-200' }}"></div>
                        <span class="block {{ $status === \App\Enums\OnlineOrderStatus::Completed ? 'font-medium text-neutral-900' : 'text-neutral-400' }}">{{ __('Delivered & paid') }}</span>
                    </li>
                </ol>
            @endif
        </div>

        @if ($qr)
            <div class="border-b border-neutral-100 px-6 py-6 text-center">
                <p class="text-sm font-medium text-neutral-900">{{ __('Scan with your banking app') }}</p>
                <img src="{{ $qr }}" alt="VietQR" class="mx-auto mt-3 h-56 w-56">
                <p class="mt-3 text-sm text-neutral-700">
                    {{ \App\Support\Money::format($order->amountDue()) }} · {{ str_replace('-', '', $order->code) }}<br>
                    {{ config('storefront.bank.name') }} · {{ config('storefront.bank.account') }}
                </p>
                <p class="mt-2 text-xs text-neutral-500">{{ __('Pay before :time, or the order is cancelled. We confirm the transfer by hand.', ['time' => $order->expires_at->timezone(config('reports.timezone'))->format('H:i d/m')]) }}</p>
            </div>
        @endif

        <div class="p-6">
            <ul class="divide-y divide-neutral-100 text-sm">
                @foreach ($order->items as $item)
                    <li class="flex items-baseline justify-between gap-4 py-3 first:pt-0">
                        <span class="text-neutral-700">
                            <span class="font-medium text-neutral-900">{{ $item->product_name }}</span>
                            <span class="text-neutral-400">× {{ $item->quantity }}</span>
                        </span>
                        <span class="shrink-0 font-medium text-neutral-900">{{ \App\Support\Money::format($item->total) }}</span>
                    </li>
                @endforeach
            </ul>

            @if ($order->fulfilment === \App\Enums\Fulfilment::Delivery)
                <div class="flex items-baseline justify-between gap-4 border-t border-neutral-100 py-3 text-sm">
                    <span class="text-neutral-700">{{ __('Delivery fee') }}</span>
                    <span class="font-medium text-neutral-900">{{ \App\Support\Money::format($order->delivery_fee) }}</span>
                </div>
            @endif

            <div class="mt-4 flex items-baseline justify-between border-t border-neutral-200/80 pt-4">
                <span class="text-sm font-medium text-neutral-600">{{ __('Total') }}</span>
                <span class="text-xl font-semibold tracking-tight text-neutral-900">{{ \App\Support\Money::format($order->amountDue()) }}</span>
            </div>

            <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-neutral-50 px-4 py-3 text-xs text-neutral-600">
                <span>{{ $order->customer_name }} · •••{{ substr($order->phone, -3) }}</span>
                @if ($order->address)
                    <span class="text-neutral-500">{{ $order->address }}{{ $order->delivery_area ? ' · '.$order->delivery_area : '' }}</span>
                @endif
            </div>

            <div class="mt-6">
                <a href="{{ route('shop.home') }}"
                   class="inline-flex w-full items-center justify-center rounded-xl bg-neutral-900 px-4 py-3 text-sm font-medium text-white transition hover:bg-neutral-800">
                    {{ __('Keep shopping') }}
                </a>
            </div>
        </div>
    </div>
@endsection
