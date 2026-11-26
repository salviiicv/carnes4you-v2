<x-layouts.app title="Mi cuenta">
    <h1 class="text-2xl font-bold">Hola, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-neutral-600">Tu cuenta está lista. Aquí verás tus pedidos y tus datos.</p>
</x-layouts.app>