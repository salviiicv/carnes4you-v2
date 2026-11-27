@use('App\Support\Price')
@use('App\Enums\Allergen')

<x-layouts.app :title="$product->name">
    <nav class="text-sm text-neutral-500">
        <a href="{{ route('catalog') }}" class="hover:text-red-700">Productos</a>
        /
        <a href="{{ route('catalog.category', $product->category->slug) }}" class="hover:text-red-700">{{ $product->category->name }}</a>
    </nav>

    <div class="mt-4 grid gap-8 md:grid-cols-2">

        {{-- Imágenes: la primera grande y el resto en miniatura --}}
        <div>
            @php($mainImage = $product->images->firstWhere('is_primary', true) ?? $product->images->first())

            <div class="aspect-square overflow-hidden rounded-lg border border-neutral-200 bg-neutral-100">
                @if ($mainImage)
                    <img
                        src="{{ Storage::disk('public')->url($mainImage->path) }}"
                        alt="{{ $mainImage->alt_text ?: $product->name }}"
                        class="h-full w-full object-cover"
                    >
                @else
                    <div class="flex h-full items-center justify-center text-neutral-400">Sin imagen</div>
                @endif
            </div>

            @if ($product->images->count() > 1)
                <div class="mt-3 grid grid-cols-4 gap-3">
                    @foreach ($product->images->where('id', '!=', $mainImage->id) as $image)
                        <div class="aspect-square overflow-hidden rounded-md border border-neutral-200 bg-neutral-100">
                            <img
                                src="{{ Storage::disk('public')->url($image->path) }}"
                                alt="{{ $image->alt_text ?: $product->name }}"
                                loading="lazy"
                                class="h-full w-full object-cover"
                            >
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Datos del producto --}}
        <div>
            @if ($product->is_pack)
                <span class="inline-block rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Pack</span>
            @endif

            <h1 class="mt-1 text-3xl font-bold">{{ $product->name }}</h1>

            @if ($product->short_description)
                <p class="mt-2 text-neutral-600">{{ $product->short_description }}</p>
            @endif

            <p class="mt-4 text-3xl font-bold text-red-700">
                {{ Price::format(Price::grossCents($product)) }}
                <span class="text-base font-normal text-neutral-500">/ {{ Price::unitLabel($product) }}</span>
            </p>
            <p class="text-xs text-neutral-500">IVA incluido</p>

            <p class="mt-4 text-sm text-neutral-600">
                Se vende desde {{ Price::quantityLabel($product->min_quantity, $product->unit_type) }},
                de {{ Price::quantityLabel($product->step_quantity, $product->unit_type) }} en {{ Price::quantityLabel($product->step_quantity, $product->unit_type) }}.
            </p>

            @if ($product->is_pack && $product->pack_contents)
                <div class="mt-6 rounded-lg border border-neutral-200 bg-white p-4">
                    <h2 class="font-semibold">Contenido del pack</h2>
                    <p class="mt-1 text-sm text-neutral-700">{!! nl2br(e($product->pack_contents)) !!}</p>
                </div>
            @endif

            {{-- Añadir al carrito --}}
            <div class="mt-8 rounded-lg border border-neutral-200 bg-white p-5">
                @auth
                    <form method="POST" action="{{ route('cart.store') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">

                        <div>
                            <label for="quantity" class="block text-sm font-medium text-neutral-800">
                                Cantidad ({{ Price::unitLabel($product) }})
                            </label>
                            <input
                                id="quantity"
                                name="quantity"
                                type="text"
                                inputmode="decimal"
                                value="{{ old('quantity', Price::quantityInput((string) $product->min_quantity)) }}"
                                required
                                class="mt-1 block w-40 rounded-md border border-neutral-300 bg-white px-3 py-2 shadow-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                            >
                            @error('quantity')
                                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($product->preparationTypes->isNotEmpty())
                            <div>
                                <label for="preparation_type_id" class="block text-sm font-medium text-neutral-800">Preparación</label>
                                <select
                                    id="preparation_type_id"
                                    name="preparation_type_id"
                                    class="mt-1 block w-full rounded-md border border-neutral-300 bg-white px-3 py-2 shadow-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                                >
                                    <option value="">Sin preparación</option>
                                    @foreach ($product->preparationTypes as $preparation)
                                        @php($extra = Price::grossFromNet((string) $preparation->extra_price_net, (string) $product->vat_rate))
                                        <option value="{{ $preparation->id }}" @selected((string) old('preparation_type_id') === (string) $preparation->id)>
                                            {{ $preparation->name }}{{ $extra > 0 ? ' (+' . Price::format($extra) . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('preparation_type_id')
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        <div>
                            <label for="notes" class="block text-sm font-medium text-neutral-800">Nota para el carnicero (opcional)</label>
                            <input
                                id="notes"
                                name="notes"
                                type="text"
                                maxlength="255"
                                value="{{ old('notes') }}"
                                placeholder="Grosor 1 cm, sin grasa..."
                                class="mt-1 block w-full rounded-md border border-neutral-300 bg-white px-3 py-2 shadow-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                            >
                            @error('notes')
                                <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <x-button>Añadir al carrito</x-button>
                    </form>
                @else
                    <p class="text-sm text-neutral-700">Para hacer un pedido necesitas una cuenta.</p>
                    <div class="mt-3 flex gap-3">
                        <a href="{{ route('login') }}" class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800">Entrar</a>
                        <a href="{{ route('register') }}" class="rounded-md border border-neutral-300 px-4 py-2 text-sm font-medium hover:border-red-600">Crear cuenta</a>
                    </div>
                @endauth
            </div>
        </div>
    </div>

    {{-- Descripción e información --}}
    <div class="mt-10 grid gap-8 md:grid-cols-2">
        @if ($product->description)
            <div>
                <h2 class="text-lg font-semibold">Descripción</h2>
                <p class="mt-2 text-neutral-700">{!! nl2br(e($product->description)) !!}</p>
            </div>
        @endif

        <div>
            <h2 class="text-lg font-semibold">Información</h2>

            <dl class="mt-2 space-y-2 text-sm">
                @if ($product->origin)
                    <div class="flex gap-2"><dt class="font-medium">Origen:</dt><dd class="text-neutral-700">{{ $product->origin }}</dd></div>
                @endif

                @if ($product->storage_notes)
                    <div class="flex gap-2"><dt class="font-medium">Conservación:</dt><dd class="text-neutral-700">{{ $product->storage_notes }}</dd></div>
                @endif

                @if (! empty($product->allergens))
                    <div class="flex gap-2">
                        <dt class="font-medium">Alérgenos:</dt>
                        <dd class="text-neutral-700">
                            {{ collect($product->allergens)->map(fn ($key) => Allergen::tryFrom($key)?->getLabel() ?? $key)->implode(', ') }}
                        </dd>
                    </div>
                @endif
            </dl>
        </div>
    </div>

    @if ($related->isNotEmpty())
        <section class="mt-12">
            <h2 class="text-xl font-bold">Más de {{ $product->category->name }}</h2>

            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($related as $item)
                    <x-product-card :product="$item" />
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>