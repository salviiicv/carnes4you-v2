<x-layouts.tpv title="Activar este equipo">
    <div class="mx-auto max-w-md rounded-lg border border-neutral-200 bg-white p-6">
        <h1 class="text-xl font-bold">Activar este equipo como terminal</h1>
        <p class="mt-2 text-sm text-neutral-600">
            Escribe el código de activación que te dio el administrador al crear el terminal.
            Solo hace falta hacerlo una vez en cada equipo.
        </p>

        <form method="POST" action="{{ url('/tpv/activar') }}" class="mt-5 space-y-4">
            @csrf

            <div>
                <label for="token" class="block text-sm font-medium">Código de activación</label>
                <input
                    id="token"
                    name="token"
                    type="text"
                    autocomplete="off"
                    autofocus
                    required
                    class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 font-mono text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                >
                @error('token')
                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="w-full rounded-md bg-red-700 px-4 py-3 text-lg font-medium text-white hover:bg-red-800">
                Activar
            </button>
        </form>
    </div>
</x-layouts.tpv>