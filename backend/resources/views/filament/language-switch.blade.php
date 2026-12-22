{{-- Admin language switch (ADR-034). --}}
<nav aria-label="{{ __('Language') }}" style="display: flex; justify-content: center; gap: .75rem;">
    @foreach (config('app.supported_locales') as $locale)
        <x-filament::link
            :href="route('language', $locale)"
            :color="app()->getLocale() === $locale ? 'primary' : 'gray'"
            :weight="app()->getLocale() === $locale ? 'bold' : 'medium'"
            :title="$locale === 'vi' ? 'Tiếng Việt' : 'English'"
            :lang="$locale"
        >{{ strtoupper($locale) }}</x-filament::link>
    @endforeach
</nav>
