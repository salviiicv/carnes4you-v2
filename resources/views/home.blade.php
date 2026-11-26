<x-layouts.app title="Inicio">
    <section class="py-12 text-center">
        <h1 class="text-4xl font-bold text-neutral-900">Carne de confianza, ahora online</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-neutral-600">
            Haz tu pedido desde casa y recógelo en tu tienda carnes4you cuando esté listo.
        </p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('catalog') }}" class="rounded-md bg-red-700 px-6 py-3 font-medium text-white hover:bg-red-800">
                Ver productos
            </a>

            @guest
            <a href="{{ route('register') }}" class="mt-8 inline-block rounded-md bg-red-700 px-6 py-3 font-medium text-white hover:bg-red-800">
                Crear mi cuenta
            </a>
            @endguest
        </div>
    </section>

    @if ($categories->isNotEmpty())
        <section class="mt-8">
            <h2 class="text-xl font-bold">Categorías</h2>

            <div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ($categories as $category)
                    <a href="{{ route('catalog.category', $category->slug) }}" class="rounded-lg border border-neutral-200 bg-white p-5 text-center font-medium hover:border-red-600 hover:text-red-700">
                        {{ $category->name }}
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($featured->isNotEmpty())
        <section class="mt-12">
            <h2 class="text-xl font-bold">Destacados</h2>
            
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($featured as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>