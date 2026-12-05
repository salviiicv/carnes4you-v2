<x-layouts.tpv title="Inicio" :terminal="$terminal">

    <div class="grid gap-6 md:grid-cols-2">

        {{-- Estado de la caja --}}
        <div class="rounded-lg border border-neutral-200 bg-white p-6">
            <h1 class="text-xl font-bold">{{ $terminal->name }}</h1>
            <p class="text-sm text-neutral-600">
                {{ $terminal->store->name }} · {{ $terminal->store->street }}, {{ $terminal->store->city }}
            </p>

            <div class="mt-5">
                @if ($session)
                    <p class="inline-block rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">Caja abierta</p>
                    <p class="mt-2 text-sm text-neutral-600">
                        Desde el {{ $session->opened_at->timezone('Europe/Madrid')->format('d/m/Y \a \l\a\s H:i') }}
                    </p>
                @else
                    <p class="inline-block rounded-full bg-neutral-200 px-3 py-1 text-sm font-medium text-neutral-700">Caja cerrada</p>
                    <p class="mt-2 text-sm text-neutral-600">Para vender hay que abrir la caja (próximo paso).</p>
                @endif
            </div>
        </div>

        {{-- Comprobación de identificación (provisional) --}}
        <div class="rounded-lg border border-neutral-200 bg-white p-6">
            <h2 class="text-lg font-bold">Comprobar identificación</h2>
            <p class="mt-1 text-sm text-neutral-600">
                En cada venta, apertura y cierre de caja, el empleado se identifica con su código y su PIN.
            </p>

            <form method="POST" action="{{ route('tpv.identify') }}" class="mt-4 space-y-4">
                @csrf

                <div>
                    <label for="employee_code" class="block text-sm font-medium">Código de empleado</label>
                    <input
                        id="employee_code"
                        name="employee_code"
                        type="text"
                        value="{{ old('employee_code') }}"
                        autocomplete="off"
                        required
                        class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg uppercase focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                    >
                    @error('employee_code')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="pin" class="block text-sm font-medium">PIN</label>
                    <input
                        id="pin"
                        name="pin"
                        type="password"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="off"
                        required
                        class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg tracking-widest focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                    >
                    @error('pin')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="w-full rounded-md bg-neutral-900 px-4 py-3 font-medium text-white hover:bg-neutral-700">
                    Comprobar
                </button>
            </form>
        </div>
    </div>
</x-layouts.tpv>