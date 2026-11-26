@use('App\Support\Price')

@props(['product'])

@php
    // La imagen principal; si no hay ninguna marcada, la primera
    $image = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
@endphp

<a href="{{ route('product', $product->slug) }}" class="group flex flex-col overflow-hidden rounded-lg border border-neutral-200 bg-white hover:border-red-600">
    <div class="aspect-square bg-neutral-100">
        @if ($image)
            <img
                src="{{ Storage::disk('public')->url($image->path) }}"
                alt="{{ $image->alt_text ?: $product->name }}"
                loading="lazy"
                class="h-full w-full object-cover"
            >
        @else
            <div class="flex h-full items-center justify-center text-sm text-neutral-400">Sin imagen</div>
        @endif
    </div>

    <div class="flex flex-1 flex-col p-4">
        <p class="text-xs uppercase tracking-wide text-neutral-500">{{ $product->category->name }}</p>
        <h3 class="mt-1 font-semibold group-hover:text-red-700">{{ $product->name }}</h3>

        @if ($product->is_pack)
            <span class="mt-2 inline-block w-fit rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Pack</span>
        @endif

        <p class="mt-auto pt-3 text-lg font-bold text-red-700">
            {{ Price::format(Price::grossCents($product)) }}
            <span class="text-sm font-normal text-neutral-500">/ {{ Price::unitLabel($product) }}</span>
        </p>
    </div>
</a>