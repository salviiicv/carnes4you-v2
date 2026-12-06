@use('App\Support\Price')

<x-layouts.tpv title="Resumen de cierre" :terminal="$terminal">

    @php
        $money = fn (string $value): string => Price::format(Price::toUnits($value, 2));
        $difference = Price::toUnits((string) $session->difference, 2);
    @endphp

    <div class="mx-auto max-w-2xl rounded-lg border border-neutral-200 bg-white p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold">Resumen de cierre de caja</h1>
                <p class="text-sm text-neutral-600">{{ $terminal->store->name }} · {{ $terminal->name }}</p>
            </div>

            <button type="button" onclick="window.print()" class="rounded-md border border-neutral-300 px-4 py-2 text-sm hover:border-red-600 print:hidden">
                Imprimir
            </button>
        </div>

        <dl class="mt-5 grid gap-2 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-neutral-500">Apertura</dt>
                <dd>{{ $session->opened_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }} · {{ trim($session->openedBy->name . ' ' . $session->openedBy->surname) }}</dd>
            </div>
            <div>
                <dt class="text-neutral-500">Cierre</dt>
                <dd>{{ $session->closed_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }} · {{ trim($session->closedBy->name . ' ' . $session->closedBy->surname) }}</dd>
            </div>
        </dl>

        <h2 class="mt-6 font-semibold">Ventas</h2>
        <dl class="mt-2 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-neutral-600">Ventas realizadas</dt><dd>{{ $summary['sales_count'] }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">En efectivo</dt><dd>{{ $money($summary['cash_sales']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Con tarjeta</dt><dd>{{ $money($summary['card_sales']) }}</dd></div>
            <div class="flex justify-between border-t border-neutral-200 pt-2 font-semibold"><dt>Total ventas</dt><dd>{{ $money($summary['total_sales']) }}</dd></div>
        </dl>

        <h2 class="mt-6 font-semibold">Efectivo</h2>
        <dl class="mt-2 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-neutral-600">Fondo inicial</dt><dd>{{ $money($summary['starting_cash']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Ventas en efectivo</dt><dd>+ {{ $money($summary['cash_sales']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Devoluciones en efectivo</dt><dd>− {{ $money($summary['cash_refunds']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Entradas</dt><dd>+ {{ $money($summary['cash_in']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Salidas</dt><dd>− {{ $money($summary['cash_out']) }}</dd></div>
            <div class="flex justify-between border-t border-neutral-200 pt-2"><dt class="text-neutral-600">Efectivo esperado</dt><dd>{{ $money((string) $session->expected_cash) }}</dd></div>
            <div class="flex justify-between"><dt class="text-neutral-600">Efectivo contado</dt><dd>{{ $money((string) $session->closing_cash) }}</dd></div>
            <div class="flex justify-between border-t border-neutral-200 pt-2 text-base font-bold {{ $difference === 0 ? 'text-green-700' : 'text-red-700' }}">
                <dt>Diferencia</dt>
                <dd>{{ $difference > 0 ? '+' : '' }}{{ Price::format($difference) }}</dd>
            </div>
        </dl>

        @if ($difference !== 0)
            <p class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {{ $difference > 0 ? 'Hay más efectivo del esperado.' : 'Falta efectivo respecto a lo esperado.' }}
            </p>
        @endif

        @if ($session->notes)
            <p class="mt-4 text-sm text-neutral-600"><span class="font-medium text-neutral-800">Notas:</span> {{ $session->notes }}</p>
        @endif

        <a href="{{ route('tpv') }}" class="mt-6 inline-block text-sm text-red-700 hover:underline print:hidden">← Volver al TPV</a>
    </div>
</x-layouts.tpv>