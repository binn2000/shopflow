@extends('web.shop.layout')

@section('content')
    @if ($term === '' && $category === 0 && $products->currentPage() === 1)
        <section class="mb-8 overflow-hidden rounded-3xl border border-neutral-200/80 bg-white p-6 shadow-xs sm:p-8">
            <div class="max-w-2xl">
                <p class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                    {{ __('Online shop') }}
                </p>
                <h1 class="mt-3 text-2xl font-semibold tracking-tight text-neutral-900 sm:text-3xl">{{ $shop->name }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-neutral-600 sm:text-base">{{ __('We call you to confirm your order.') }}</p>
            </div>
            <div class="mt-6 grid gap-3 border-t border-neutral-100 pt-5 text-xs text-neutral-600 sm:grid-cols-3">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-700" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" /></svg>
                    </span>
                    <span class="font-medium text-neutral-700">{{ \App\Storefront\VietQr::configured() ? __('Cash on receipt or bank transfer') : __('Pay on delivery') }}</span>
                </div>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-700" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" /></svg>
                    </span>
                    <span class="font-medium text-neutral-700">{{ __('Quick phone confirmation') }}</span>
                </div>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-700" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" /></svg>
                    </span>
                    <span class="font-medium text-neutral-700">{{ __('Delivery or store pickup') }}</span>
                </div>
            </div>
        </section>
    @endif

    <div class="mb-6 space-y-4">
        <form method="get" action="{{ route('shop.home') }}" class="flex gap-2">
            @if ($category > 0)
                <input type="hidden" name="category" value="{{ $category }}">
            @endif
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0Z" />
                </svg>
                <input type="search"
                       name="q"
                       value="{{ $term }}"
                       maxlength="100"
                       placeholder="{{ __('Search products') }}"
                       aria-label="{{ __('Search products') }}"
                       class="w-full rounded-xl border border-neutral-200 bg-white py-2.5 pr-4 pl-10 text-sm text-neutral-900 placeholder:text-neutral-400 shadow-2xs transition focus:border-neutral-900 focus:ring-2 focus:ring-neutral-900/10 focus:outline-none">
            </div>
            <button class="rounded-xl bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white shadow-2xs transition hover:bg-neutral-800">
                {{ __('Search') }}
            </button>
        </form>

        @if ($categories->isNotEmpty())
            <nav aria-label="{{ __('Category') }}" class="no-scrollbar flex items-center gap-2 overflow-x-auto pb-1">
                <a href="{{ route('shop.home', array_filter(['q' => $term ?: null])) }}"
                   class="shrink-0 rounded-full px-3.5 py-1.5 text-sm font-medium transition {{ $category === 0 ? 'bg-neutral-900 text-white' : 'border border-neutral-200 bg-white text-neutral-600 hover:border-neutral-300 hover:text-neutral-900' }}">
                    {{ __('All categories') }}
                </a>
                @foreach ($categories as $item)
                    <a href="{{ route('shop.home', array_filter(['q' => $term ?: null, 'category' => $item->id])) }}"
                       class="shrink-0 rounded-full px-3.5 py-1.5 text-sm font-medium transition {{ $category === $item->id ? 'bg-neutral-900 text-white' : 'border border-neutral-200 bg-white text-neutral-600 hover:border-neutral-300 hover:text-neutral-900' }}">
                        {{ $item->name }}
                    </a>
                @endforeach
            </nav>
        @endif
    </div>

    @if ($products->isEmpty())
        <div class="rounded-2xl border border-neutral-200/80 bg-white px-6 py-16 text-center">
            <p class="text-base font-medium text-neutral-900">{{ __('No products found.') }}</p>
            @if ($term !== '' || $category > 0)
                <a href="{{ route('shop.home') }}" class="mt-4 inline-flex items-center rounded-full border border-neutral-200 px-4 py-2 text-sm font-medium text-neutral-700 transition hover:border-neutral-300 hover:bg-neutral-50">
                    {{ __('All products') }}
                </a>
            @endif
        </div>
    @else
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
            @foreach ($products as $product)
                @php($minPrice = $product->variants->min('price'))
                @php($maxPrice = $product->variants->max('price'))
                @php($isSoldOut = in_array($product->id, $soldOut, true))
                <a href="{{ route('shop.product', $product->id) }}"
                   class="group flex flex-col overflow-hidden rounded-2xl border border-neutral-200/80 bg-white shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:border-neutral-300 hover:shadow-md">
                    <div class="relative overflow-hidden bg-neutral-100">
                        <div class="{{ $isSoldOut ? 'opacity-40 grayscale' : '' }}">
                            @include('web.shop.picture', ['product' => $product])
                        </div>
                        @if ($isSoldOut)
                            <span class="absolute top-2.5 right-2.5 rounded-full bg-rose-600 px-2.5 py-0.5 text-[11px] font-semibold text-white shadow-2xs">
                                {{ __('Out of stock') }}
                            </span>
                        @endif
                        @if ($product->variants->count() > 1)
                            <span class="absolute top-2.5 left-2.5 rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-medium text-neutral-700 shadow-2xs backdrop-blur-xs">
                                {{ __(':count options', ['count' => $product->variants->count()]) }}
                            </span>
                        @endif
                    </div>
                    <div class="flex flex-1 flex-col justify-between p-3.5 sm:p-4">
                        <h2 class="line-clamp-2 text-sm font-medium leading-snug text-neutral-900 group-hover:text-emerald-700">
                            {{ $product->name }}
                        </h2>
                        <p class="mt-2 text-sm font-semibold tracking-tight text-neutral-900 sm:text-base">
                            @if ($maxPrice > $minPrice)
                                {{ \App\Support\Money::format($minPrice) }} – {{ \App\Support\Money::format($maxPrice) }}
                            @else
                                {{ \App\Support\Money::format($minPrice) }}
                            @endif
                        </p>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($products->hasPages())
            <div class="mt-8">{{ $products->links() }}</div>
        @endif
    @endif
@endsection
