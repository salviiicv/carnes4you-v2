<x-layouts.app title="Verifica tu email">
    <div class="mx-auto max-w-md text-center">
        <h1 class="text-2xl font-bold">Revisa tu correo</h1>

        <p class="mt-4 text-neutral-700">
            Te hemos enviado un enlace de verificación a
            <strong>{{ auth()->user()->email }}</strong>.
            Ábrelo para poder hacer pedidos.
        </p>

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <x-button>Reenviar el enlace</x-button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="text-sm text-neutral-600 hover:underline">Salir</button>
        </form>
    </div>
</x-layouts.app>