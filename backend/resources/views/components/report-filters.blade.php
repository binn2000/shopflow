@props(['page'])
<x-filament::section>
    <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:end;">
        <label style="display:grid; gap:.25rem;">
            <span class="fi-fo-field-label-content">{{ __('Store') }}</span>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="storeId">
                    @foreach ($page->stores() as $store)
                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
        @if ($page->hasPeriod())
            <label style="display:grid; gap:.25rem;">
                <span class="fi-fo-field-label-content">{{ __('From') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="from" />
                </x-filament::input.wrapper>
            </label>
            <label style="display:grid; gap:.25rem;">
                <span class="fi-fo-field-label-content">{{ __('To') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="to" />
                </x-filament::input.wrapper>
            </label>
        @endif
    </div>
</x-filament::section>
