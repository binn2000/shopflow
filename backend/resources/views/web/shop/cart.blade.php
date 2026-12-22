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
                    <p class="mt-1 text-xs leading-relaxed text-neutral-500">{{ __('You pay when you receive the goods. We call you to confirm.') }}</p>
                </div>

                <div class="space-y-3">
                    @foreach ([
                        'name' => [__('Your name'), 'text', 'name', true],
                        'phone' => [__('Phone number'), 'tel', 'tel', true],
                        'address' => [__('Delivery address (leave empty to pick up)'), 'text', 'street-address', false],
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

                <div class="border-t border-neutral-100 pt-4">
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm text-neutral-600">{{ __('Total') }}</span>
                        <span class="text-xl font-semibold tracking-tight text-neutral-900">{{ \App\Support\Money::format($total) }}</span>
                    </div>
                    <p class="mt-1 text-right text-xs text-neutral-400">{{ __('Prices include VAT.') }}</p>
                </div>

                <button class="w-full rounded-xl bg-neutral-900 px-4 py-3 text-sm font-medium text-white shadow-xs transition hover:bg-neutral-800">
                    {{ __('Place order') }}
                </button>
            </form>
        </div>
    @endif
@endsection
