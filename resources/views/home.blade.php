<x-layouts.app title="Inicio">
    <section class="py-12 text-center">
        <h1 class="text-4xl font-bold text-neutral-900">Carne de confianza, ahora online</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-neutral-600">
            Haz tu pedido desde casa y recógelo en tu tienda carnes4you cuando esté listo.
        </p>

        @guest
            <a href="{{ route('register') }}" class="mt-8 inline-block rounded-md bg-red-700 px-6 py-3 font-medium text-white hover:bg-red-800">
                Crear mi cuenta
            </a>
        @endguest
    </section>
</x-layouts.app>