@use('App\Support\Price')
@use('App\Enums\UnitType')

<x-layouts.app title="Hacer el pedido">
    <h1 class="text-2xl font-bold">Hacer el pedido</h1>

    @error('cart')
        <div class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    @error('lines')
        <div class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $message }}
        </div>
    @enderror

    <div class="mt-6 grid gap-8 lg:grid-cols-3">

        <div class="space-y-6 lg:col-span-2">

            {{-- Líneas --}}
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <h2 class="font-semibold">Tu pedido</h2>

                <ul class="mt-3 divide-y divide-neutral-100">
                    @foreach ($quote['lines'] as $line)
                        <li class="flex items-start justify-between gap-4 py-3 text-sm">
                            <div>
                                <p class="font-medium">{{ $line['product']->name }}</p>
                                <p class="text-neutral-600">
                                    {{ Price::quantityLabel((string) $line['item']->quantity, $line['product']->unit_type) }}
                                    @if ($line['preparation'])
                                        · {{ $line['preparation']->name }}
                                    @endif
                                </p>
                                @if ($line['item']->notes)
                                    <p class="text-neutral-500">Nota: {{ $line['item']->notes }}</p>
                                @endif
                            </div>
                            <p class="font-semibold">{{ Price::format($line['totals']['gross']) }}</p>
                        </li>
                    @endforeach
                </ul>

                <a href="{{ route('cart') }}" class="text-sm text-red-700 hover:underline">Modificar el carrito</a>
            </div>

            {{-- Código de descuento --}}
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <h2 class="font-semibold">Código de descuento</h2>

                @if ($discount)
                    <div class="mt-3 flex items-center justify-between rounded-md bg-green-50 px-4 py-3 text-sm text-green-800">
                        <span>
                            Código <strong>{{ $discount->code }}</strong> aplicado
                            ({{ $discount->is_percentage ? rtrim(rtrim((string) $discount->amount, '0'), '.') . ' %' : Price::format(\App\Support\Price::toUnits((string) $discount->amount, 2)) }}).
                        </span>

                        <form method="POST" action="{{ route('checkout.discount.remove') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-700 hover:underline">Quitar</button>
                        </form>
                    </div>
                @else
                    <form method="POST" action="{{ route('checkout.discount') }}" class="mt-3 flex gap-2">
                        @csrf
                        <input
                            type="text"
                            name="discount_code"
                            value="{{ old('discount_code') }}"
                            placeholder="Tu código"
                            class="w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm uppercase focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                        >
                        <button type="submit" class="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm hover:border-red-600">Aplicar</button>
                    </form>

                    @error('discount_code')
                        <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror

                    @if ($discountError)
                        <p class="mt-2 text-sm text-red-700">{{ $discountError }}</p>
                    @endif
                @endif
            </div>

            {{-- Recogida y notas --}}
            <form id="place-order" method="POST" action="{{ route('checkout.place') }}" class="space-y-6">
                @csrf

                <div class="rounded-lg border border-neutral-200 bg-white p-5">
                    <h2 class="font-semibold">Dónde lo recoges</h2>

                    @forelse ($stores as $store)
                        @php($available = $storeAvailability[$store->id] ?? false)

                        <label class="mt-3 flex items-start gap-3 rounded-md border border-neutral-200 p-3 text-sm has-[:checked]:border-red-600 {{ $available ? '' : 'cursor-not-allowed bg-neutral-50' }}">
                            <input
                                type="radio"
                                name="store_id"
                                value="{{ $store->id }}"
                                @disabled(! $available)
                                @checked($available && (string) old('store_id', count(array_filter($storeAvailability)) === 1 ? $store->id : '') === (string) $store->id)
                                class="mt-1 text-red-700 focus:ring-red-600"
                            >
                            <span>
                                <span class="block font-medium">{{ $store->name }}</span>
                                <span class="block text-neutral-600">{{ $store->street }}, {{ $store->postal_code }} {{ $store->city }}</span>

                                @if ($available)
                                    <span class="mt-1 block text-xs font-medium text-green-700">
                                        Disponible para tu pedido
                                    </span>
                                @else
                                    <span class="mt-1 block text-xs font-medium text-red-700">
                                        Existencias insuficientes para tu pedido
                                    </span>
                                @endif
                            </span>
                        </label>
                    @empty
                        <p class="mt-3 text-sm text-red-700">Ahora mismo no hay ninguna tienda disponible para recoger pedidos.</p>
                    @endforelse

                    @error('store_id')
                        <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Facturación --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-5">
                    <h2 class="font-semibold">Facturación</h2>

                    @if ($requiresFullInvoice)
                        <input type="hidden" name="full_invoice" value="1">

                        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
                            Por el importe de tu pedido, es obligatorio emitir una factura completa.
                        </p>
                    @else
                        <p class="mt-2 text-sm text-neutral-600">
                            Se emitirá una factura simplificada, salvo que solicites una factura completa.
                        </p>

                        <label class="mt-3 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                id="full_invoice"
                                name="full_invoice"
                                value="1"
                                @checked(old('full_invoice'))
                                class="rounded border-neutral-300 text-red-700 focus:ring-red-600"
                            >
                            Solicitar factura completa
                        </label>
                    @endif
                    <div id="invoice-customer-fields" class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach ([
                            'legal_name' => 'Nombre completo o razón social',
                            'tax_id' => 'NIF / CIF',
                            'street' => 'Dirección fiscal',
                            'postal_code' => 'Código postal',
                            'city' => 'Localidad',
                            'province' => 'Provincia',
                            'country' => 'País (código ISO)',
                        ] as $field => $label)
                            <div>
                                <label for="invoice_{{ $field }}" class="block text-sm font-medium">
                                    {{ $label }}
                                </label>

                                <input
                                    type="text"
                                    id="invoice_{{ $field }}"
                                    name="invoice_customer[{{ $field }}]"
                                    value="{{ old('invoice_customer.' . $field, $field === 'country' ? 'ES' : '') }}"
                                    class="mt-1 block w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                                >

                                @error($field)
                                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-lg border border-neutral-200 bg-white p-5">
                    <label for="notes" class="font-semibold">Notas para la tienda (opcional)</label>
                    <textarea
                        id="notes"
                        name="notes"
                        rows="3"
                        maxlength="500"
                        class="mt-2 block w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                    >{{ old('notes') }}</textarea>
                    @error('notes')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
            </form>
        </div>

        {{-- Resumen --}}
        <aside class="lg:col-span-1">
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <h2 class="font-semibold">Resumen</h2>

                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-neutral-600">Productos (IVA incluido)</dt>
                        <dd>{{ Price::format($quote['base_total']) }}</dd>
                    </div>

                    @if ($quote['discount_gross'] > 0)
                        <div class="flex justify-between text-green-700">
                            <dt>Descuento</dt>
                            <dd>−{{ Price::format($quote['discount_gross']) }}</dd>
                        </div>
                    @endif

                    <div class="flex justify-between border-t border-neutral-200 pt-2 text-xs text-neutral-500">
                        <dt>Base imponible</dt>
                        <dd>{{ Price::format($quote['net']) }}</dd>
                    </div>
                    <div class="flex justify-between text-xs text-neutral-500">
                        <dt>IVA</dt>
                        <dd>{{ Price::format($quote['vat']) }}</dd>
                    </div>

                    <div class="flex justify-between border-t border-neutral-200 pt-2 text-base font-bold">
                        <dt>Total a pagar</dt>
                        <dd>{{ Price::format($quote['total']) }}</dd>
                    </div>
                </dl>

                @if (! in_array(true, $storeAvailability, true))
                    <p class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
                        Ningún establecimiento dispone de existencias suficientes
                        para preparar tu pedido. Modifica las cantidades del carrito.
                    </p>
                @endif

                <button type="submit" form="place-order" @disabled(! in_array(true, $storeAvailability, true))
                        class="mt-5 w-full rounded-md bg-red-700 px-4 py-3 font-medium text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50">
                    Hacer el pedido
                </button>
                <p class="mt-2 text-xs text-neutral-500">
                    El pago se hace online. Cuando el pedido esté listo te avisaremos por email y lo recogerás en la tienda.
                </p>
            </div>
        </aside>
    </div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const checkbox = document.getElementById('full_invoice');
        const fields = document.getElementById('invoice-customer-fields');
        const requiresFullInvoice = @json($requiresFullInvoice);

        const updateInvoiceFields = () => {
            const showFields = requiresFullInvoice || Boolean(checkbox?.checked);

            fields.classList.toggle('hidden', !showFields);

            fields.querySelectorAll('input').forEach((input) => {
                input.disabled = !showFields;
                input.required = showFields;
            });
        };

        checkbox?.addEventListener('change', updateInvoiceFields);

        updateInvoiceFields();
    });
</script>

</x-layouts.app>