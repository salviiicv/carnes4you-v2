@use('App\Support\Price')

<x-layouts.tpv title="Inicio" :terminal="$terminal">

    @if ($overnight)
        <div class="mb-6 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">
            <strong>Atención:</strong> esta caja lleva abierta desde el
            {{ $session->opened_at->timezone('Europe/Madrid')->format('d/m/Y \a \l\a\s H:i') }}.
            Cierra la jornada anterior y abre una nueva.
        </div>
    @endif

    {{-- ============================ CAJA CERRADA ============================ --}}
    @if (! $session)
        <div class="grid gap-6 md:grid-cols-2">
            <div class="rounded-lg border border-neutral-200 bg-white p-6">
                <h1 class="text-xl font-bold">{{ $terminal->name }}</h1>
                <p class="text-sm text-neutral-600">
                    {{ $terminal->store->name }} · {{ $terminal->store->street }}, {{ $terminal->store->city }}
                </p>

                <p class="mt-5 inline-block rounded-full bg-neutral-200 px-3 py-1 text-sm font-medium text-neutral-700">Caja cerrada</p>
                <p class="mt-2 text-sm text-neutral-600">Para vender hay que abrir la caja de la jornada.</p>

                @if ($lastClosed)
                    <a href="{{ route('tpv.cash.summary', $lastClosed->id) }}" class="mt-5 inline-block text-sm text-red-700 hover:underline">
                        Ver el resumen del último cierre
                        ({{ $lastClosed->closed_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }})
                    </a>
                @endif
            </div>

            <div class="rounded-lg border border-neutral-200 bg-white p-6">
                <h2 class="text-lg font-bold">Abrir la caja</h2>

                @error('caja', 'open')
                    <p class="mt-2 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('tpv.cash.open') }}" class="mt-4 space-y-4">
                    @csrf

                    <x-tpv.identify bag="open" />

                    <label class="block">
                        <span class="block text-sm font-medium">Fondo inicial de efectivo (€)</span>
                        <input
                            name="starting_cash"
                            type="text"
                            inputmode="decimal"
                            autocomplete="off"
                            required
                            class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                        >
                        @error('starting_cash', 'open')
                            <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="block">
                        <span class="block text-sm font-medium">Nota (opcional)</span>
                        <input name="notes" type="text" maxlength="255" class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                    </label>

                    <button type="submit" class="w-full rounded-md bg-red-700 px-4 py-3 text-lg font-medium text-white hover:bg-red-800">
                        Abrir caja
                    </button>
                </form>
            </div>
        </div>

    {{-- ============================ CAJA ABIERTA ============================ --}}
    @else
        <div class="grid gap-6 md:grid-cols-2">

            {{-- Estado y totales --}}
            <div class="rounded-lg border border-neutral-200 bg-white p-6">
                <h1 class="text-xl font-bold">{{ $terminal->name }}</h1>
                <p class="text-sm text-neutral-600">
                    {{ $terminal->store->name }} · {{ $terminal->store->street }}, {{ $terminal->store->city }}
                </p>

                <p class="mt-5 inline-block rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">Caja abierta</p>
                <p class="mt-2 text-sm text-neutral-600">
                    Desde el {{ $session->opened_at->timezone('Europe/Madrid')->format('d/m/Y \a \l\a\s H:i') }}
                    por {{ trim($session->openedBy->name . ' ' . $session->openedBy->surname) }}.
                </p>

                <dl class="mt-5 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-neutral-600">Fondo inicial</dt><dd>{{ Price::format($totals['starting']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-neutral-600">Ventas en efectivo</dt><dd>{{ Price::format($totals['cash_sales'] - $totals['cash_refunds']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-neutral-600">Ventas con tarjeta</dt><dd>{{ Price::format($totals['card_sales'] - $totals['card_refunds']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-neutral-600">Entradas de efectivo</dt><dd>{{ Price::format($totals['cash_in']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-neutral-600">Salidas de efectivo</dt><dd>{{ Price::format($totals['cash_out']) }}</dd></div>
                    <div class="flex justify-between border-t border-neutral-200 pt-2"><dt class="text-neutral-600">Ventas realizadas</dt><dd>{{ $totals['sales_count'] }}</dd></div>
                </dl>

                <p class="mt-4 text-xs text-neutral-500">
                    El efectivo esperado no se muestra hasta cerrar la caja, para que el recuento sea honesto.
                </p>

                <a href="{{ route('tpv.sale') }}" class="mt-5 block w-full rounded-md bg-neutral-900 px-4 py-4 text-center text-xl font-bold text-white hover:bg-neutral-700">
                    Nueva venta
                </a>
            </div>

            {{-- Operaciones --}}
            <div class="space-y-6">

                <div class="rounded-lg border border-neutral-200 bg-white p-6">
                    <h2 class="text-lg font-bold">Entrada o salida de efectivo</h2>

                    @error('caja', 'movement')
                        <p class="mt-2 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror

                    <form method="POST" action="{{ route('tpv.cash.movement') }}" class="mt-4 space-y-4">
                        @csrf

                        <x-tpv.identify bag="movement" />

                        <div class="grid grid-cols-2 gap-3">
                            <label class="block">
                                <span class="block text-sm font-medium">Tipo</span>
                                <select name="movement_type" class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                                    <option value="in">Entrada</option>
                                    <option value="out">Salida</option>
                                </select>
                            </label>

                            <label class="block">
                                <span class="block text-sm font-medium">Importe (€)</span>
                                <input name="amount" type="text" inputmode="decimal" autocomplete="off" required
                                       class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                                @error('amount', 'movement')
                                    <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                                @enderror
                            </label>
                        </div>

                        <label class="block">
                            <span class="block text-sm font-medium">Motivo</span>
                            <input name="reason" type="text" maxlength="255" required placeholder="Cambio, compra de bolsas..."
                                   class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            @error('reason', 'movement')
                                <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                            @enderror
                        </label>

                        <button type="submit" class="w-full rounded-md bg-neutral-900 px-4 py-3 font-medium text-white hover:bg-neutral-700">
                            Registrar movimiento
                        </button>
                    </form>
                </div>

                <div class="rounded-lg border border-neutral-200 bg-white p-6">
                    <h2 class="text-lg font-bold">Cerrar la caja</h2>
                    <p class="mt-1 text-sm text-neutral-600">Cuenta el efectivo del cajón y escribe lo que hay.</p>

                    @error('caja', 'close')
                        <p class="mt-2 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror

                    <form method="POST" action="{{ route('tpv.cash.close') }}" class="mt-4 space-y-4"
                          onsubmit="return confirm('¿Cerrar la caja? Ya no se podrá modificar.')">
                        @csrf

                        <x-tpv.identify bag="close" />

                        <label class="block">
                            <span class="block text-sm font-medium">Efectivo contado (€)</span>
                            <input name="counted_cash" type="text" inputmode="decimal" autocomplete="off" required
                                   class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            @error('counted_cash', 'close')
                                <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="block">
                            <span class="block text-sm font-medium">Nota (opcional)</span>
                            <input name="notes" type="text" maxlength="255" class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                        </label>

                        <button type="submit" class="w-full rounded-md bg-red-700 px-4 py-3 text-lg font-medium text-white hover:bg-red-800">
                            Cerrar caja
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Ventas de la jornada --}}
        <div class="mt-6 rounded-lg border border-neutral-200 bg-white p-6">
            <h2 class="text-lg font-bold">Últimas ventas de esta jornada</h2>

            @if ($sales->isEmpty())
                <p class="mt-2 text-sm text-neutral-500">Todavía no hay ventas.</p>
            @else
                <ul class="mt-3 divide-y divide-neutral-100 text-sm">
                    @foreach ($sales as $sale)
                        <li>
                            <a href="{{ route('tpv.sale.ticket', $sale->order_number) }}" class="flex items-center justify-between gap-4 py-2 hover:bg-neutral-50">
                                <span>
                                    <span class="font-medium">{{ $sale->order_number }}</span>
                                    <span class="text-neutral-500">· {{ $sale->placed_at->timezone('Europe/Madrid')->format('H:i') }}</span>
                                </span>
                                <span class="font-semibold">{{ Price::format(Price::toUnits((string) $sale->total_gross, 2)) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Movimientos de efectivo --}}
        <div class="mt-6 rounded-lg border border-neutral-200 bg-white p-6">
            <h2 class="text-lg font-bold">Movimientos de efectivo de esta jornada</h2>

            @if ($movements->isEmpty())
                <p class="mt-2 text-sm text-neutral-500">Todavía no hay movimientos.</p>
            @else
                <ul class="mt-3 divide-y divide-neutral-100 text-sm">
                    @foreach ($movements as $movement)
                        <li class="flex items-center justify-between gap-4 py-2">
                            <span>
                                <span class="font-medium {{ $movement->movement_type->value === 'in' ? 'text-green-700' : 'text-red-700' }}">
                                    {{ $movement->movement_type->value === 'in' ? 'Entrada' : 'Salida' }}
                                </span>
                                · {{ $movement->reason }}
                                <span class="text-neutral-500">
                                    ({{ trim($movement->user->name . ' ' . $movement->user->surname) }},
                                    {{ $movement->created_at->timezone('Europe/Madrid')->format('H:i') }})
                                </span>
                            </span>
                            <span class="font-semibold">{{ Price::format(Price::toUnits((string) $movement->amount, 2)) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</x-layouts.tpv>