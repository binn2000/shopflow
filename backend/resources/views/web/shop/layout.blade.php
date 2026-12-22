<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', __('Online shop')) · {{ $shop->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen flex-col bg-neutral-50 font-sans text-neutral-900 antialiased selection:bg-emerald-100 selection:text-emerald-900">
<header class="sticky top-0 z-30 border-b border-neutral-200/80 bg-white/85 backdrop-blur-md">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
        <a href="{{ route('shop.home') }}" class="group flex min-w-0 items-center gap-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-neutral-900 text-sm font-semibold text-white transition group-hover:bg-emerald-700" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
            <span class="truncate text-base font-semibold tracking-tight text-neutral-900 sm:text-lg">{{ $shop->name }}</span>
        </a>

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <a href="{{ request()->fullUrlWithQuery(['lang' => app()->getLocale() === 'vi' ? 'en' : 'vi']) }}"
               class="whitespace-nowrap rounded-full border border-neutral-200 bg-white px-2.5 py-1.5 text-xs font-medium text-neutral-600 transition hover:border-neutral-300 hover:text-neutral-900 sm:px-3">
                {{ app()->getLocale() === 'vi' ? 'EN' : 'VI' }}
            </a>
            <a href="{{ route('shop.cart') }}"
               class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-neutral-900 px-3.5 py-2 text-sm font-medium text-white shadow-xs transition hover:bg-neutral-800 sm:gap-2 sm:px-4">
                <svg class="h-4 w-4 text-neutral-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7V6a3 3 0 0 1 6 0v1" />
                </svg>
                <span>{{ __('Cart') }}</span>
                <span class="inline-flex min-w-5 items-center justify-center rounded-full {{ $cartCount > 0 ? 'bg-emerald-500 text-white' : 'bg-neutral-700 text-neutral-200' }} px-1.5 py-0.5 text-xs font-semibold leading-none">
                    {{ $cartCount }}
                </span>
            </a>
        </div>
    </div>
</header>

<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 sm:py-8">
    @if (session('status'))
        <div class="mb-6 flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
            <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
            </svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
            <ul class="space-y-1">
                @foreach ($errors->all() as $error)
                    <li class="flex items-start gap-2">
                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-rose-500" aria-hidden="true"></span>
                        <span>{{ $error }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

<footer class="mt-12 border-t border-neutral-200/80 bg-white">
    <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-6 text-sm text-neutral-500 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div>
            <p class="font-medium text-neutral-900">{{ $shop->name }}</p>
            @if ($shop->address || $shop->phone)
                <p class="mt-0.5 text-xs text-neutral-500">
                    {{ collect([$shop->address, $shop->phone])->filter()->implode(' · ') }}
                </p>
            @endif
        </div>
        <p class="text-xs text-neutral-500">{{ __('You pay when you receive the goods. We call you to confirm.') }}</p>
    </div>
</footer>
</body>
</html>
