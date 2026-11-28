<x-layouts.app title="Mi cuenta">
    <h1 class="text-2xl font-bold">Hola, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-neutral-600">Tu cuenta está lista. Aquí verás tus pedidos y tus datos.</p>

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <a href="{{ route('orders') }}" class="rounded-lg border border-neutral-200 bg-white p-5 hover:border-red-600">
            <h2 class="font-semibold">Mis pedidos</h2>
            <p class="mt-1 text-sm text-neutral-600">Consulta el estado de tus pedidos y dónde recogerlos.</p>
        </a>

        <a href="{{ route('account.profile') }}" class="rounded-lg border border-neutral-200 bg-white p-5 hover:border-red-600">
            <h2 class="font-semibold">Mis datos</h2>
            <p class="mt-1 text-sm text-neutral-600">Nombre, teléfono, contraseña y preferencias de correo.</p>
        </a>
    </div>
</x-layouts.app>