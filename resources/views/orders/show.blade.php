@use('App\Support\Price')
@use('App\Enums\UnitType')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\OrderPaymentStatus')
@use('App\Enums\InvoiceType')
@use('App\Enums\InvoiceStatus')

<x-layouts.app :title="'Pedido ' . $order->order_number">
    <a href="{{ route('orders') }}" class="text-sm text-red-700 hover:underline">← Mis pedidos</a>

    <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Pedido {{ $order->order_number }}</h1>

        @php
            $statusColor = match ($order->fulfillment_status) {
                FulfillmentStatus::PendingPayment => 'bg-amber-100 text-amber-800',
                FulfillmentStatus::Cancelled, FulfillmentStatus::NotPickedUp => 'bg-neutral-200 text-neutral-700',
                FulfillmentStatus::Ready, FulfillmentStatus::Completed => 'bg-green-100 text-green-800',
                default => 'bg-blue-100 text-blue-800',
            };
        @endphp

        <span class="rounded-full px-3 py-1 text-sm font-medium {{ $statusColor }}">
            {{ $order->fulfillment_status->getLabel() }}
        </span>
    </div>

    <p class="mt-1 text-sm text-neutral-500">
        Hecho el {{ $order->placed_at->timezone('Europe/Madrid')->format('d/m/Y \a \l\a\s H:i') }}
    </p>

    @error('payment')
        <div class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    {{-- Pendiente de pago --}}
    @if ($order->fulfillment_status === FulfillmentStatus::PendingPayment)
        @if (request('pago') === 'ok')
            {{-- El cliente ya ha pagado en Stripe y estamos esperando la confirmación: se recarga solo unas veces --}}
            <div class="mt-6 rounded-lg border border-blue-200 bg-blue-50 p-5">
                <h2 class="font-semibold text-blue-900">Estamos confirmando tu pago…</h2>
                <p class="mt-1 text-sm text-blue-800">Esta página se actualizará sola en unos segundos.</p>
            </div>

            <script>
                setTimeout(function () {
                    var url = new URL(window.location.href);
                    var attempt = parseInt(url.searchParams.get('n') || '0', 10);

                    if (attempt < 10) {
                        url.searchParams.set('n', attempt + 1);
                        window.location.href = url.toString();
                    }
                }, 3000);
            </script>
        @else
            <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-5">
                <h2 class="font-semibold text-amber-900">Pendiente de pago</h2>

                @if (request('pago') === 'cancelado')
                    <p class="mt-1 text-sm text-amber-800">No se ha completado el pago. Puedes volver a intentarlo.</p>
                @endif

                <p class="mt-1 text-sm text-amber-800">
                    Tienes hasta las {{ $order->payment_expires_at->timezone('Europe/Madrid')->format('H:i') }}
                    (del {{ $order->payment_expires_at->timezone('Europe/Madrid')->format('d/m/Y') }}) para pagarlo.
                    Pasado ese plazo, el pedido se cancela solo.
                </p>

                <div class="mt-4 flex flex-wrap items-center gap-4">
                    <form method="POST" action="{{ route('orders.pay', $order->order_number) }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-red-700 px-5 py-2 font-medium text-white hover:bg-red-800">
                            Pagar ahora
                        </button>
                    </form>

                    <form method="POST" action="{{ route('orders.cancel', $order->order_number) }}"
                          onsubmit="return confirm('¿Seguro que quieres cancelar el pedido?')">
                        @csrf
                        <button type="submit" class="text-sm text-red-700 hover:underline">Cancelar el pedido</button>
                    </form>
                </div>
            </div>
        @endif
    @endif

    {{-- Pagado --}}
    @if ($order->payment_status === OrderPaymentStatus::Paid && $order->fulfillment_status === FulfillmentStatus::Received)
        <div class="mt-6 rounded-lg border border-green-200 bg-green-50 p-5">
            <h2 class="font-semibold text-green-900">¡Pago recibido!</h2>
            <p class="mt-1 text-sm text-green-800">
                Hemos recibido tu pedido. Te avisaremos por email cuando esté listo para recoger.
            </p>
        </div>
    @endif

    <div class="mt-6 grid gap-8 lg:grid-cols-3">

        {{-- Líneas --}}
        <div class="rounded-lg border border-neutral-200 bg-white p-5 lg:col-span-2">
            <h2 class="font-semibold">Productos</h2>

            <ul class="mt-3 divide-y divide-neutral-100">
                @foreach ($order->items as $item)
                    <li class="flex items-start justify-between gap-4 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ $item->product_name }}</p>
                            <p class="text-neutral-600">
                                {{ Price::quantityLabel((string) $item->quantity, UnitType::from($item->unit_type)) }}
                                @if ($item->preparation_name)
                                    · {{ $item->preparation_name }}
                                @endif
                            </p>
                            @if ($item->notes)
                                <p class="text-neutral-500">Nota: {{ $item->notes }}</p>
                            @endif
                        </div>
                        <p class="font-semibold">{{ Price::format(Price::toUnits((string) $item->total_gross, 2)) }}</p>
                    </li>
                @endforeach
            </ul>
        </div>

        <aside class="space-y-6 lg:col-span-1">
            {{-- Totales --}}
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <h2 class="font-semibold">Importes</h2>

                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-neutral-600">Base imponible</dt>
                        <dd>{{ Price::format(Price::toUnits((string) $order->subtotal_net, 2)) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-neutral-600">IVA</dt>
                        <dd>{{ Price::format(Price::toUnits((string) $order->tax_amount, 2)) }}</dd>
                    </div>

                    @if ($order->discount_code)
                        <div class="flex justify-between text-green-700">
                            <dt>Descuento ({{ $order->discount_code }})</dt>
                            <dd>−{{ Price::format(Price::toUnits((string) $order->discount_amount, 2)) }}</dd>
                        </div>
                    @endif

                    <div class="flex justify-between border-t border-neutral-200 pt-2 text-base font-bold">
                        <dt>Total</dt>
                        <dd>{{ Price::format(Price::toUnits((string) $order->total_gross, 2)) }}</dd>
                    </div>
                </dl>

                <p class="mt-3 text-xs text-neutral-500">
                    Pago: {{ $order->payment_status->getLabel() }}
                </p>
            </div>

            {{-- Recogida --}}
            <div class="rounded-lg border border-neutral-200 bg-white p-5 text-sm">
                <h2 class="font-semibold">Recogida en tienda</h2>
                <p class="mt-2 font-medium">{{ $order->store->name }}</p>
                <p class="text-neutral-600">{{ $order->store->street }}, {{ $order->store->postal_code }} {{ $order->store->city }}</p>

                @if ($order->store->phone)
                    <p class="text-neutral-600">Tel. {{ $order->store->phone }}</p>
                @endif

                @if ($order->customer_notes)
                    <p class="mt-3 text-neutral-600"><span class="font-medium text-neutral-800">Tus notas:</span> {{ $order->customer_notes }}</p>
                @endif
            </div>

            {{-- Facturas del pedido --}}
            @if ($order->invoices->isNotEmpty())
                <div class="rounded-lg border border-neutral-200 bg-white p-5 text-sm">
                    <h2 class="font-semibold">Facturas</h2>

                    <ul class="mt-3 divide-y divide-neutral-100">
                        @foreach ($order->invoices as $invoice)
                            @can('view', $invoice)
                                <li class="space-y-2 py-3">
                                    <p class="font-medium">
                                        {{ sprintf('%s-%06d', $invoice->series, $invoice->number) }}
                                    </p>

                                    <p class="text-neutral-600">
                                        {{ match ($invoice->invoice_type) {
                                            InvoiceType::Simplified => 'Factura simplificada',
                                            InvoiceType::Full => 'Factura completa',
                                            InvoiceType::Rectifying => 'Factura rectificativa',
                                        } }}
                                    </p>

                                    <p class="text-neutral-500">
                                        Emitida el {{ $invoice->issued_at->timezone('Europe/Madrid')->format('d/m/Y') }}
                                    </p>

                                    <p class="text-neutral-600">
                                        Estado: {{ match ($invoice->status) {
                                            InvoiceStatus::Issued => 'Emitida',
                                            InvoiceStatus::Replaced => 'Sustituida',
                                            InvoiceStatus::Voided => 'Anulada',
                                        } }}
                                    </p>

                                    <p class="font-semibold">
                                        {{ Price::format(Price::toUnits((string) $invoice->total_gross, 2)) }}
                                    </p>

                                    @can('download', $invoice)
                                        <a href="{{ route('invoices.download', $invoice) }}"
                                        class="inline-block rounded-md border border-red-700 px-3 py-2 font-medium text-red-700 hover:bg-red-50">
                                            Descargar PDF
                                        </a>
                                    @endcan
                                </li>
                            @endcan
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</x-layouts.app>