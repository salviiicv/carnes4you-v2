<x-layouts.app :title="$category?->name ?? 'Products'">
    <div class="grid gap-8 md:grid-cols-4">
        
        <aside class="md:col-span-1">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-neutral-500">Categorías</h2>

            <ul class="mt-3 space-y-1 text-sm">
                <li>
                    <a href="{{ route('catalog') }}" class="{{ $category ? 'hover:text-red-700' : 'font-semibold text-red-700' }}">
                        Todos los productos
                    </a>
                </li>

                @foreach ($categories as $parent)
                    <li>
                        <a href="{{ route('catalog.category', $parent->slug) }}"
                            class="{{ $category?->id === $parent->id ? 'font-semibold text-red-700' : 'hover:text-red-700' }}">
                            {{ $parent->name }}
                        </a>

                        @if ($parent->children->isNotEmpty())
                            <ul class="ml-3 mt-1 space-y-1 border-l border-neutral-200 pl-3">
                                @foreach ($parent->children as $child)
                                    <li>
                                        <a href="{{ route('catalog.category', $child->slug) }}"
                                            class="{{ $category?->id === $child->id ? 'font-semibold text-red-700' : 'hover:text-red-700' }}">
                                            {{ $child->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </aside>

        <section class="md:col-span-3">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">{{ $category?->name ?? 'Todos los productos' }}</h1>
                    <p class="text-sm text-neutral-500">{{ $products->total() }} {{ $products->total() === 1 ? 'producto' : 'productos' }}</p>
                </div>

                <form method="GET"
                        action="{{ $category ? route('catalog.category', $category->slug) : route('catalog') }}"
                        class="flex flex-wrap items-center gap-2">
                    <input type="search" name="q" value="{{ $search }}" placeholder="Buscar producto..."
                            class="rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">

                    <select name="orden" oncharge="this.form.submit()"
                            class="rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                        <option value="nombre" @selected($sort === 'nombre')>Nombre</option>
                        <option value="precio-asc" @selected($sort === 'precio-asc')>Precio: de menor a mayor</option>
                        <option value="precio-desc" @selected($sort === 'precio-desc')>Precio: de mayor a menor</option>    
                    </select>

                    <button type="submit" class="rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm hover:border-red-600">
                        Buscar
                    </button>
                </form>
            </div>

            <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-3">
                @forelse ($products as $product)
                    <x-product-card :product="$product" />
                @empty
                    <p class="col-span-full rounded-lg border border-dashed border-neutral-300 p-8 text-center text-neutral-500">
                        No hemos encontrado productos con esos criterios.
                    </p>
                @endforelse
            </div>

            <div class="mt-8">
                {{ $products->links() }}
            </div>
        </section>
    </div>
</x-layouts.app>