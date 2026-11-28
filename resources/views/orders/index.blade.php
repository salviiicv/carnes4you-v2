@use('App\Support\Price')

<x-layouts.app title="Mis pedidos">
    <a href="{{ route('account') }}" class="text-sm text-red-700 hover:underline">← Mi cuenta</a>
    <h1 class="mt-2 text-2xl font-bold">Mis pedidos</h1>

    @if ($orders->isEmpty())
        <div class="mt-6 rounded-lg border border-dashed border-neutral-300 p-10 text-center">
            <p class="text-neutral-600">Todavía no has hecho ningún pedido.</p>
            <a href="{{ route('catalog') }}" class="mt-4 inline-block rounded-md bg-red-700 px-5 py-2 font-medium text-white hover:bg-red-800">
                Ver productos
            </a>
        </div>
    @else
        <div class="mt-6 divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-white">
            @foreach ($orders as $order)
                <a href="{{ route('orders.show', $order->order_number) }}" class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-neutral-50">
                    <div>
                        <p class="font-semibold">{{ $order->order_number }}</p>
                        <p class="text-sm text-neutral-500">{{ $order->placed_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</p>
                    </div>

                    <div class="text-right">
                        <p class="font-semibold">{{ Price::format(Price::toUnits((string) $order->total_gross, 2)) }}</p>
                        <p class="text-sm text-neutral-600">{{ $order->fulfillment_status->getLabel() }}</p>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $orders->links() }}
        </div>
    @endif
</x-layouts.app>