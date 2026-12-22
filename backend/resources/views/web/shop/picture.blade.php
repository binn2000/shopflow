@php($imgClass = $class ?? 'aspect-square w-full')
@if ($product->image_path)
    <img src="{{ route('shop.image', $product->id) }}"
         alt="{{ $product->name }}"
         loading="lazy"
         class="{{ $imgClass }} object-cover transition duration-300 group-hover:scale-105">
@else
    <div class="flex {{ $imgClass }} items-center justify-center bg-gradient-to-br from-neutral-100 to-neutral-200/70 text-3xl font-semibold tracking-tight text-neutral-400" aria-hidden="true">
        {{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}
    </div>
@endif
