@use('App\Support\Price')
@use('App\Enums\UnitType')
@use('App\Enums\FulfillmentStatus')

<x-layouts.tpv title="Pedidos online" :terminal="$terminal">

    <h1 class="text-xl font-bold">Pedidos online para preparar y entregar</h1>
    <p class="mt-1 text-sm text-neutral-600">
        Los pedidos ya están pagados. Cada acción pide tu código y tu PIN.
    </p>

    @if ($orders->isEmpty())
        <div class="mt-6 rounded-lg border border-dashed border-neutral-300 bg-white p-10 text-center text-neutral-500">
            No hay pedidos online pendientes.
        </div>
    @else
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            @foreach ($orders as $order)
                @php
                    $bag = 'order_' . $order->id;
                    $badge = match ($order->fulfillment_status) {
                        FulfillmentStatus::Received => 'bg-blue-100 text-blue-800',
                        FulfillmentStatus::Preparing => 'bg-indigo-100 text-indigo-800',
                        default => 'bg-green-100 text-green-800',
                    };
                @endphp

                <div wire:key="order-{{ $order->id }}" class="rounded-lg border border-neutral-200 bg-white p-5">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="text-lg font-bold">{{ $order->order_number }}</p>
                            <p class="text-sm text-neutral-600">
                                {{ $order->placed_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                                · {{ $order->customer_name }}
                                @if ($order->customer_phone) · {{ $order->customer_phone }} @endif
                            </p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-sm font-medium {{ $badge }}">{{ $order->fulfillment_status->getLabel() }}</span>
                    </div>

                    <ul class="mt-4 divide-y divide-neutral-100 text-sm">
                        @foreach ($order->items as $item)
                            <li class="py-2">
                                <span class="font-medium">{{ $item->product_name }}</span>
                                <span class="text-neutral-600">
                                    · {{ Price::quantityLabel((string) $item->quantity, UnitType::from($item->unit_type)) }}
                                    @if ($item->preparation_name) · {{ $item->preparation_name }} @endif
                                </span>
                                @if ($item->notes)
                                    <span class="block text-neutral-500">Nota: {{ $item->notes }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($order->customer_notes)
                        <p class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                            <span class="font-medium">Nota del cliente:</span> {{ $order->customer_notes }}
                        </p>
                    @endif

                    @if ($order->fulfillment_status === FulfillmentStatus::Ready && $order->expires_at)
                        <p class="mt-3 text-sm text-neutral-600">
                            Reservado hasta el {{ $order->expires_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}.
                        </p>
                    @endif

                    <form method="POST" action="{{ route('tpv.orders.update', $order->order_number) }}" class="mt-4 space-y-3">
                        @csrf

                        <x-tpv.identify :bag="$bag" />

                        @error('status', $bag)
                            <p class="rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                        @enderror

                        <div class="flex flex-wrap gap-3">
                            @if ($order->fulfillment_status === FulfillmentStatus::Received)
                                <button type="submit" name="action" value="prepare"
                                        class="rounded-md bg-neutral-900 px-4 py-3 font-medium text-white hover:bg-neutral-700">
                                    Empezar a preparar
                                </button>
                            @endif

                            @if (in_array($order->fulfillment_status, [FulfillmentStatus::Received, FulfillmentStatus::Preparing], true))
                                <button type="submit" name="action" value="ready"
                                        class="rounded-md bg-green-700 px-4 py-3 font-medium text-white hover:bg-green-800">
                                    Marcar listo (avisa al cliente)
                                </button>
                            @endif

                            @if ($order->fulfillment_status === FulfillmentStatus::Ready)
                                <button type="submit" name="action" value="deliver"
                                        class="rounded-md bg-red-700 px-4 py-3 font-medium text-white hover:bg-red-800">
                                    Entregado al cliente
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</x-layouts.tpv>