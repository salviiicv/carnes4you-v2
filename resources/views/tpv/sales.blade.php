@use('App\Support\Price')
@use('App\Enums\InvoiceType')
@use('App\Enums\InvoiceStatus')

<x-layouts.tpv title="Ventas" :terminal="$terminal">

    <h1 class="text-xl font-bold">Ventas de mostrador</h1>

    {{-- Filtros --}}
    <form method="GET" action="{{ route('tpv.sales') }}" class="mt-4 flex flex-wrap items-end gap-4 rounded-lg border border-neutral-200 bg-white p-4">
        <label class="block">
            <span class="block text-sm font-medium">Día</span>
            <input type="date" name="date" value="{{ $date }}"
                   class="mt-1 rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
        </label>

        <label class="block">
            <span class="block text-sm font-medium">Empleado</span>
            <select name="employee" class="mt-1 rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                <option value="">Todos</option>
                @foreach ($employees as $employee)
                    <option value="{{ $employee->id }}" @selected($employeeId === $employee->id)>
                        {{ trim($employee->name . ' ' . $employee->surname) }}
                    </option>
                @endforeach
            </select>
        </label>

        <button type="submit" class="rounded-md bg-neutral-900 px-5 py-2 font-medium text-white hover:bg-neutral-700">Ver</button>
    </form>

    {{-- Totales --}}
    <div class="mt-6 grid gap-4 sm:grid-cols-4">
        <div class="rounded-lg border border-neutral-200 bg-white p-4">
            <p class="text-sm text-neutral-500">Ventas</p>
            <p class="text-2xl font-bold">{{ $sales->total() }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white p-4">
            <p class="text-sm text-neutral-500">Efectivo</p>
            <p class="text-2xl font-bold">{{ Price::format($cashCents) }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white p-4">
            <p class="text-sm text-neutral-500">Tarjeta</p>
            <p class="text-2xl font-bold">{{ Price::format($cardCents) }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white p-4">
            <p class="text-sm text-neutral-500">Total</p>
            <p class="text-2xl font-bold text-red-700">{{ Price::format($totalCents) }}</p>
        </div>
    </div>

    {{-- Listado --}}
    <div class="mt-6 rounded-lg border border-neutral-200 bg-white">
        @if ($sales->isEmpty())
            <p class="p-8 text-center text-neutral-500">No hay ventas con esos filtros.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutral-200 text-neutral-500">
                    <tr>
                        <th class="px-4 py-3 font-medium">Ticket</th>
                        <th class="px-4 py-3 font-medium">Hora</th>
                        <th class="px-4 py-3 font-medium">Empleado</th>
                        <th class="px-4 py-3 font-medium">Pago</th>
                        <th class="px-4 py-3 font-medium">Facturas</th>
                        <th class="px-4 py-3 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    @foreach ($sales as $sale)
                        @php($payment = $sale->payments->firstWhere('payment_type.value', 'payment'))
                        <tr class="hover:bg-neutral-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('tpv.sale.ticket', $sale->order_number) }}" class="font-medium text-red-700 hover:underline">{{ $sale->order_number }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $sale->placed_at->timezone('Europe/Madrid')->format('H:i') }}</td>
                            <td class="px-4 py-3">{{ trim($sale->employee->name . ' ' . $sale->employee->surname) }}</td>
                            <td class="px-4 py-3">
                                {{ $payment ? ($payment->payment_method->value === 'cash' ? 'Efectivo' : 'Tarjeta') : '—' }}
                            </td>
                            <td class="px-4 py-3">
                                @forelse ($sale->invoices as $invoice)
                                    <div class="mb-2 last:mb-0">
                                        <a href="{{ $invoice->invoice_type === InvoiceType::Simplified
                                            ? route('tpv.invoices.download', $invoice->id)
                                            : route('tpv.sale.ticket', $sale->order_number) }}"
                                            class="font-medium text-red-700 hover:underline">
                                            {{ sprintf('%s-%06d', $invoice->series, $invoice->number) }}
                                        </a>

                                        <p class="text-xs text-neutral-500">
                                            {{ match($invoice->invoice_type) {
                                                InvoiceType::Simplified => 'Simplificada',
                                                InvoiceType::Full => 'Completa',
                                                InvoiceType::Rectifying => 'Rectificativa',
                                            } }}
                                            .
                                            {{ match($invoice->status) {
                                                InvoiceStatus::Issued => 'Emitida',
                                                InvoiceStatus::Replaced => 'Sustituida',
                                                InvoiceStatus::Voided => 'Anulada',
                                            } }}
                                        </p>
                                    </div>
                                @empty
                                    <span class="text-neutral-400">Sin facturas</span>
                                @endforelse
                            </td>
                            <td class="px-4 py-3 text-right font-semibold">{{ Price::format(Price::toUnits((string) $sale->total_gross, 2)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-6">
        {{ $sales->links() }}
    </div>
</x-layouts.tpv>