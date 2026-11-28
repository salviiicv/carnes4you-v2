@use('App\Support\Price')

<x-layouts.app title="Carrito">
    <h1 class="text-2xl font-bold">Tu carrito</h1>

    @error('cart')
        <div class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    @if (count($summary['lines']) === 0)
        <div class="mt-6 rounded-lg border border-dashed border-neutral-300 p-10 text-center">
            <p class="text-neutral-600">Tu carrito está vacío.</p>
            <a href="{{ route('catalog') }}" class="mt-4 inline-block rounded-md bg-red-700 px-5 py-2 font-medium text-white hover:bg-red-800">
                Ver productos
            </a>
        </div>
    @else
        @if ($summary['has_unavailable'])
            <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Hay productos que ya no están disponibles. No suman al total: quítalos del carrito para poder hacer el pedido.
            </div>
        @endif

        @error('quantity')
            <div class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
        @enderror

        <div class="mt-6 grid gap-8 lg:grid-cols-3">

            {{-- Líneas --}}
            <div class="space-y-4 lg:col-span-2">
                @foreach ($summary['lines'] as $line)
                    @php
                        $item = $line['item'];
                        $product = $line['product'];
                    @endphp

                    <div class="rounded-lg border border-neutral-200 bg-white p-4 {{ $line['available'] ? '' : 'opacity-60' }}">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                @if ($line['available'])
                                    <a href="{{ route('product', $product->slug) }}" class="font-semibold hover:text-red-700">{{ $product->name }}</a>
                                @else
                                    <p class="font-semibold">{{ $product?->name ?? 'Producto eliminado' }}</p>
                                    <p class="text-sm font-medium text-amber-700">No disponible</p>
                                @endif

                                @if ($line['preparation'])
                                    <p class="text-sm text-neutral-600">Preparación: {{ $line['preparation']->name }}</p>
                                @endif

                                @if ($item->notes)
                                    <p class="text-sm text-neutral-600">Nota: {{ $item->notes }}</p>
                                @endif
                            </div>

                            <p class="text-lg font-bold">
                                @if ($line['available'])
                                    {{ Price::format($line['totals']['gross']) }}
                                @else
                                    —
                                @endif
                            </p>
                        </div>

                        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
                            @if ($line['available'])
                                <form method="POST" action="{{ route('cart.update', $item->id) }}" class="flex items-end gap-2">
                                    @csrf
                                    @method('PATCH')

                                    <div>
                                        <label for="quantity-{{ $item->id }}" class="block text-xs text-neutral-500">
                                            Cantidad ({{ Price::unitLabel($product) }})
                                        </label>
                                        <input
                                            id="quantity-{{ $item->id }}"
                                            name="quantity"
                                            type="text"
                                            inputmode="decimal"
                                            value="{{ Price::quantityInput((string) $item->quantity) }}"
                                            class="mt-1 w-28 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                                        >
                                    </div>

                                    <button type="submit" class="rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm hover:border-red-600">
                                        Actualizar
                                    </button>
                                </form>
                            @else
                                <span></span>
                            @endif

                            <form method="POST" action="{{ route('cart.destroy', $item->id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-sm text-red-700 hover:underline">Quitar</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Resumen --}}
            <aside class="lg:col-span-1">
                <div class="rounded-lg border border-neutral-200 bg-white p-5">
                    <h2 class="font-semibold">Resumen</h2>

                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-neutral-600">Base imponible</dt>
                            <dd>{{ Price::format($summary['net']) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-neutral-600">IVA</dt>
                            <dd>{{ Price::format($summary['vat']) }}</dd>
                        </div>
                        <div class="flex justify-between border-t border-neutral-200 pt-2 text-base font-bold">
                            <dt>Total</dt>
                            <dd>{{ Price::format($summary['total']) }}</dd>
                        </div>
                    </dl>

                    @if ($summary['has_unavailable'])
                        <button type="button" disabled class="mt-5 w-full cursor-not-allowed rounded-md bg-red-700 px-4 py-3 font-medium text-white opacity-50">
                            Continuar con el pedido
                        </button>
                    @else
                        <a href="{{ route('checkout') }}" class="mt-5 block w-full rounded-md bg-red-700 px-4 py-3 text-center font-medium text-white hover:bg-red-800">
                            Continuar con el pedido
                        </a>
                    @endif

                    <p class="mt-2 text-xs text-neutral-500">
                        Recogerás tu pedido en la tienda que elijas.
                    </p>
                </div>
            </aside>
        </div>
    @endif
</x-layouts.app>