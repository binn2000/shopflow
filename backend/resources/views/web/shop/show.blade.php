@extends('web.shop.layout')
@section('title', $product->name)

@section('content')
    <nav aria-label="Breadcrumb" class="mb-5">
        <a href="{{ route('shop.home') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-neutral-500 transition hover:text-neutral-900">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
            </svg>
            <span>{{ __('All products') }}</span>
        </a>
    </nav>

    <div class="grid gap-8 md:grid-cols-12 md:items-start">
        <div class="mx-auto w-full max-w-md md:sticky md:top-24 md:col-span-5 md:max-w-none lg:col-span-6">
            <div class="overflow-hidden rounded-3xl border border-neutral-200/80 bg-white shadow-xs">
                @include('web.shop.picture')
            </div>
        </div>

        <div class="md:col-span-7 lg:col-span-6">
            @php($minPrice = $product->variants->min('price'))
            @php($maxPrice = $product->variants->max('price'))

            <h1 class="text-2xl font-semibold tracking-tight text-neutral-900 sm:text-3xl">{{ $product->name }}</h1>

            <p class="mt-2 text-xl font-semibold tracking-tight text-neutral-900 sm:text-2xl">
                @if ($maxPrice > $minPrice)
                    {{ \App\Support\Money::format($minPrice) }} – {{ \App\Support\Money::format($maxPrice) }}
                @else
                    {{ \App\Support\Money::format($minPrice) }}
                @endif
            </p>

            @if ($product->description)
                <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-neutral-600">{{ $product->description }}</p>
            @endif

            <div class="mt-6 space-y-3">
                @if ($product->variants->count() > 1)
                    <h2 class="text-xs font-semibold tracking-wider text-neutral-500 uppercase">{{ __('Options') }}</h2>
                @endif

                @foreach ($product->variants as $variant)
                    @php($left = $available[$variant->id])
                    <form method="post" action="{{ route('shop.cart.add') }}"
                          class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-neutral-200/80 bg-white p-4 shadow-2xs transition hover:border-neutral-300">
                        @csrf
                        <input type="hidden" name="variant" value="{{ $variant->id }}">

                        <div class="min-w-0 flex-1">
                            @if ($product->variants->count() > 1)
                                <p class="text-sm font-medium text-neutral-900">{{ $variant->name }}</p>
                            @endif
                            <p class="text-base font-semibold text-neutral-900">{{ \App\Support\Money::format($variant->price) }}</p>
                            <div class="mt-1">
                                @if ($left === 0)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">{{ __('Out of stock') }}</span>
                                @elseif ($left !== null && $left <= 5)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">{{ __('Only :count available.', ['count' => $left]) }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('Available now') }}</span>
                                @endif
                            </div>
                        </div>

                        @if ($left !== 0)
                            <div class="flex items-center gap-2">
                                <input type="number"
                                       name="quantity"
                                       value="1"
                                       min="1"
                                       max="{{ min(config('storefront.max_quantity'), $left ?? config('storefront.max_quantity')) }}"
                                       aria-label="{{ __('Quantity') }}"
                                       class="w-18 rounded-xl border border-neutral-200 bg-neutral-50 px-3 py-2 text-center text-sm font-medium text-neutral-900 focus:border-neutral-900 focus:bg-white focus:ring-2 focus:ring-neutral-900/10 focus:outline-none">
                                <button class="inline-flex items-center gap-1.5 rounded-xl bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white shadow-2xs transition hover:bg-neutral-800">
                                    <svg class="h-4 w-4 text-neutral-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    <span>{{ __('Add to cart') }}</span>
                                </button>
                            </div>
                        @endif
                    </form>
                @endforeach
            </div>

            <div class="mt-6 rounded-2xl border border-neutral-200/70 bg-neutral-100/60 p-4 text-xs leading-relaxed text-neutral-600">
                <p class="font-medium text-neutral-800">{{ __('Prices include VAT.') }}</p>
                <p class="mt-1">{{ __('You pay when you receive the goods. We call you to confirm.') }}</p>
            </div>
        </div>
    </div>
@endsection
