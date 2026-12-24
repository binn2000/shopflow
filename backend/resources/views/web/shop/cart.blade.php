@extends('web.shop.layout')
@section('title', __('Cart'))

@section('content')
    <div class="mb-6 flex items-baseline justify-between gap-4">
        <h1 class="text-2xl font-semibold tracking-tight text-neutral-900 sm:text-3xl">{{ __('Cart') }}</h1>
        @if ($cart !== [])
            <a href="{{ route('shop.home') }}" class="text-sm font-medium text-neutral-500 transition hover:text-neutral-900">{{ __('Keep shopping') }} →</a>
        @endif
    </div>

    @if ($cart === [])
        <div class="rounded-3xl border border-neutral-200/80 bg-white px-6 py-16 text-center shadow-2xs">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-neutral-100 text-neutral-400" aria-hidden="true">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7V6a3 3 0 0 1 6 0v1" />
                </svg>
            </div>
            <p class="mt-4 text-base font-medium text-neutral-900">{{ __('Your cart is empty.') }}</p>
            <a href="{{ route('shop.home') }}"
               class="mt-5 inline-flex items-center rounded-full bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-neutral-800">
                {{ __('All products') }}
            </a>
        </div>
    @else
        <div class="grid gap-8 lg:grid-cols-12 lg:items-start">
            <div class="space-y-3 lg:col-span-7">
                @foreach ($cart as $id => $quantity)
                    @php($variant = $variants[$id])
                    <div class="flex gap-4 rounded-2xl border border-neutral-200/80 bg-white p-4 shadow-2xs">
                        <a href="{{ route('shop.product', $variant->product_id) }}" class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-neutral-100">
                            @include('web.shop.picture', ['product' => $variant->product, 'class' => 'h-20 w-20'])
                        </a>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('shop.product', $variant->product_id) }}" class="text-sm font-medium text-neutral-900 hover:text-emerald-700">
                                        {{ $variant->product->name }}
                                    </a>
                                    @if ($variant->name !== \App\Models\ProductVariant::DEFAULT_NAME)
                                        <p class="mt-0.5 text-xs text-neutral-500">{{ $variant->name }}</p>
                                    @endif
                                    <p class="mt-1 text-xs text-neutral-500">{{ \App\Support\Money::format($variant->price) }} × {{ $quantity }}</p>
                                    @if ($left[$id] !== null && $quantity > $left[$id])
                                        <p class="mt-1 inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">
                                            {{ $left[$id] === 0 ? __('Out of stock') : __('Only :count available.', ['count' => $left[$id]]) }}
                                        </p>
                                    @endif
                                </div>
                                <p class="shrink-0 text-sm font-semibold text-neutral-900">{{ \App\Support\Money::format($variant->price * $quantity) }}</p>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-neutral-100 pt-3">
                                <form method="post" action="{{ route('shop.cart.update', $id) }}" class="flex items-center gap-2">
                                    @csrf @method('PATCH')
                                    <input type="number"
                                           name="quantity"
                                           value="{{ $quantity }}"
                                           min="0"
                                           max="{{ config('storefront.max_quantity') }}"
                                           aria-label="{{ __('Quantity') }}"
                                           class="w-18 rounded-lg border border-neutral-200 bg-neutral-50 px-2.5 py-1.5 text-center text-sm font-medium text-neutral-900 focus:border-neutral-900 focus:bg-white focus:outline-none">
                                    <button class="rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 transition hover:border-neutral-300 hover:bg-neutral-50">
                                        {{ __('Update') }}
                                    </button>
                                </form>

                                <form method="post" action="{{ route('shop.cart.update', $id) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="quantity" value="0">
                                    <button class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-50">
                                        {{ __('Remove') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <form method="post" action="{{ route('shop.order.place') }}"
                  class="space-y-4 rounded-3xl border border-neutral-200/80 bg-white p-6 shadow-xs lg:sticky lg:top-24 lg:col-span-5">
                @csrf
                <input type="hidden" name="uuid" value="{{ $uuid }}">
                <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

                <div>
                    <h2 class="text-lg font-semibold text-neutral-900">{{ __('Your details') }}</h2>
                    <p class="mt-1 text-xs leading-relaxed text-neutral-500">{{ __('We hold your goods for :hours hours and call you to confirm.', ['hours' => config('storefront.reservation_hours')]) }}</p>
                </div>

                <div class="space-y-3">
                    @foreach ([
                        'name' => [__('Your name'), 'text', 'name', true],
                        'phone' => [__('Phone number'), 'tel', 'tel', true],
                        'email' => [__('Email (to receive updates)'), 'email', 'email', false],
                        'address' => [__('Delivery address (for home delivery)'), 'text', 'street-address', false],
                        'note' => [__('Note'), 'text', 'off', false],
                    ] as $field => [$label, $type, $auto, $required])
                        <label class="block">
                            <span class="text-xs font-medium text-neutral-700">
                                {{ $label }}@if ($required) <span class="text-rose-500">*</span>@endif
                            </span>
                            <input type="{{ $type }}"
                                   name="{{ $field }}"
                                   value="{{ old($field) }}"
                                   autocomplete="{{ $auto }}"
                                   @required($required)
                                   class="mt-1 w-full rounded-xl border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-sm text-neutral-900 transition focus:border-neutral-900 focus:bg-white focus:ring-2 focus:ring-neutral-900/10 focus:outline-none">
                        </label>
                    @endforeach
                </div>

                @php($money = fn (int $v) => \App\Support\Money::format($v))
                <fieldset class="space-y-2">
                    <legend class="text-xs font-medium text-neutral-700">{{ __('Receiving') }}</legend>
                    @foreach ([
                        'pickup' => [__('Pick up at the store'), $money(0)],
                        'delivery' => [__('Home delivery'), $areas->isNotEmpty() ? __('By area') : ($deliveryFee === 0 ? __('Free') : $money($deliveryFee))],
                    ] as $value => [$label, $fee])
                        <label class="flex items-center gap-3 rounded-xl border border-neutral-200 px-3.5 py-2.5 text-sm">
                            <input type="radio" name="fulfilment" value="{{ $value }}" @checked(old('fulfilment', 'pickup') === $value)>
                            <span class="flex-1 text-neutral-900">{{ $label }}</span>
                            <span class="text-neutral-500">{{ $fee }}</span>
                        </label>
                    @endforeach
                    @if ($areas->isNotEmpty())
                        <label class="block">
                            <span class="text-xs font-medium text-neutral-700">{{ __('Delivery area (for home delivery)') }}</span>
                            <select name="area_id" class="mt-1 w-full rounded-xl border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-sm text-neutral-900">
                                <option value="">{{ __('Choose a delivery area.') }}</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area['id'] }}" @selected((int) old('area_id') === $area['id'])>{{ $area['name'] }} — {{ $area['fee'] === 0 ? __('Free') : $money($area['fee']) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <p class="text-xs text-neutral-400">{{ __('Free delivery from :amount.', ['amount' => $money((int) config('storefront.free_delivery_from'))]) }}</p>
                </fieldset>

                <fieldset class="space-y-2">
                    <legend class="text-xs font-medium text-neutral-700">{{ __('Payment') }}</legend>
                    @foreach (['cash' => __('Cash when you receive the goods')] + ($transfer ? ['bank_transfer' => __('Bank transfer (VietQR)')] : []) as $value => $label)
                        <label class="flex items-center gap-3 rounded-xl border border-neutral-200 px-3.5 py-2.5 text-sm text-neutral-900">
                            <input type="radio" name="payment_method" value="{{ $value }}" @checked(old('payment_method', 'cash') === $value)>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="border-t border-neutral-100 pt-4">
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm text-neutral-600">{{ __('Total') }}</span>
                        <span class="text-xl font-semibold tracking-tight text-neutral-900">{{ \App\Support\Money::format($total) }}</span>
                    </div>
                    @if ($areas->isEmpty() && $deliveryFee > 0)
                        <p class="mt-1 text-right text-xs text-neutral-500">{{ __('With home delivery: :amount', ['amount' => \App\Support\Money::format($total + $deliveryFee)]) }}</p>
                    @endif
                    <p class="mt-1 text-right text-xs text-neutral-400">{{ __('Prices include VAT.') }}</p>
                </div>

                @php($short = collect($cart)->contains(fn ($q, $id) => $left[$id] !== null && $q > $left[$id]))
                @if ($short)
                    <p role="alert" class="text-xs font-medium text-rose-700">{{ __('Some items are no longer available in that quantity. Please check your cart.') }}</p>
                @endif
                <button @disabled($short) class="w-full rounded-xl bg-neutral-900 px-4 py-3 text-sm font-medium text-white shadow-xs transition hover:bg-neutral-800 disabled:cursor-not-allowed disabled:bg-neutral-300">
                    {{ __('Place order') }}
                </button>
            </form>
        </div>
    @endif
@endsection
