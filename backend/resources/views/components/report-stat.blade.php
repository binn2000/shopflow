@props(['label', 'value', 'note' => null])
<x-filament::section>
    <div class="fi-section-header-description">{{ $label }}</div>
    <div style="font-size:1.5rem; font-weight:600;">{{ $value }}</div>
    @if ($note)<div class="fi-section-header-description">{{ $note }}</div>@endif
</x-filament::section>
