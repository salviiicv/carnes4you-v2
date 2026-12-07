@use('App\Support\Price')
@use('App\Enums\UnitType')

<x-layouts.tpv title="Ticket {{ $order->order_number }}" :terminal="$terminal">

    @php
        $money = fn (string $value): string => Price::format(Price::toUnits($value, 2));
        $payment = $order->payments->firstWhere('payment_type.value', 'payment');
        $byRate = $order->items->groupBy(fn ($item) => (string) $item->vat_rate);
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('tpv') }}" class="text-sm text-red-700 hover:underline">← Volver al TPV</a>
        <div class="flex gap-3">
            <button type="button" onclick="window.print()" class="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm hover:border-red-600">Imprimir ticket</button>
            <a href="{{ route('tpv.sale') }}" class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800">Nueva venta</a>
        </div>
    </div>

    {{-- Ticket de 80 mm --}}
    <div class="mx-auto w-[302px] bg-white p-4 font-mono text-xs leading-5 text-black shadow print:shadow-none">

        <div class="text-center">
            <p class="text-sm font-bold">{{ $order->store->legal_name }}</p>
            <p>NIF {{ $order->store->tax_id }}</p>
            <p>{{ $order->store->street }}</p>
            <p>{{ $order->store->postal_code }} {{ $order->store->city }}</p>
            @if ($order->store->phone)
                <p>Tel. {{ $order->store->phone }}</p>
            @endif
        </div>

        <div class="my-3 border-t border-dashed border-black"></div>

        <p>Ticket: {{ $order->order_number }}</p>
        <p>Fecha: {{ $order->placed_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</p>
        <p>Atendió: {{ trim($order->employee->name . ' ' . $order->employee->surname) }}</p>

        <div class="my-3 border-t border-dashed border-black"></div>

        @foreach ($order->items as $item)
            <div class="mb-1">
                <div class="flex justify-between gap-2">
                    <span>{{ $item->product_name }}</span>
                    <span class="whitespace-nowrap">{{ $money((string) $item->total_gross) }}</span>
                </div>
                <div class="pl-2 text-[11px]">
                    {{ Price::quantityLabel((string) $item->quantity, UnitType::from($item->unit_type)) }}
                    @if ($item->preparation_name) · {{ $item->preparation_name }} @endif
                </div>
            </div>
        @endforeach

        <div class="my-3 border-t border-dashed border-black"></div>

        @if ($order->discount_code)
            <div class="flex justify-between">
                <span>Descuento ({{ $order->discount_code }})</span>
                <span>−{{ $money((string) $order->discount_amount) }}</span>
            </div>
        @endif

        <div class="flex justify-between text-sm font-bold">
            <span>TOTAL</span>
            <span>{{ $money((string) $order->total_gross) }}</span>
        </div>

        <div class="my-3 border-t border-dashed border-black"></div>

        {{-- Desglose del IVA --}}
        <p class="font-bold">IVA incluido</p>
        <table class="w-full text-[11px]">
            <thead>
                <tr class="text-left">
                    <th>Tipo</th><th class="text-right">Base</th><th class="text-right">IVA</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($byRate as $rate => $items)
                    <tr>
                        <td>{{ rtrim(rtrim($rate, '0'), '.') }} %</td>
                        <td class="text-right">{{ Price::format($items->sum(fn ($i) => Price::toUnits((string) $i->total_net, 2))) }}</td>
                        <td class="text-right">{{ Price::format($items->sum(fn ($i) => Price::toUnits((string) $i->total_vat, 2))) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="my-3 border-t border-dashed border-black"></div>

        @if ($payment)
            @if ($payment->payment_method->value === 'cash')
                <div class="flex justify-between"><span>Efectivo entregado</span><span>{{ $money((string) $payment->amount_tendered) }}</span></div>
                <div class="flex justify-between"><span>Cambio</span><span>{{ $money((string) $payment->change_given) }}</span></div>
            @else
                <div class="flex justify-between"><span>Pago con tarjeta</span><span>{{ $money((string) $payment->amount) }}</span></div>
            @endif
        @endif

        <div class="my-3 border-t border-dashed border-black"></div>

        <p class="text-center">¡Gracias por su compra!</p>
        <p class="mt-1 text-center text-[10px]">Este ticket no sustituye a una factura.</p>
    </div>
</x-layouts.tpv>