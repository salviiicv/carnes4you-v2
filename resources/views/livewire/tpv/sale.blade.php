@use('App\Support\Price')

<div>
    @if (! $hasSession)
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-6 text-amber-900">
            No hay ninguna caja abierta. <a href="{{ route('tpv') }}" class="font-medium underline">Vuelve al inicio</a> para abrirla.
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-3">

            {{-- ======================= IZQUIERDA: buscar, añadir, líneas ======================= --}}
            <div class="space-y-4 lg:col-span-2">

                {{-- Buscador --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-4">
                    <input
                        type="search"
                        wire:model.live.debounce.250ms="search"
                        wire:keydown.enter="submitSearch"
                        autofocus
                        autocomplete="off"
                        placeholder="Buscar producto, SKU o escanear el código de barras…"
                        class="block w-full rounded-md border border-neutral-300 px-4 py-3 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                    >

                    @if ($results->isNotEmpty())
                        <ul class="mt-3 divide-y divide-neutral-100 rounded-md border border-neutral-200">
                            @foreach ($results as $product)
                                <li wire:key="result-{{ $product->id }}">
                                    <button type="button" wire:click="selectProduct({{ $product->id }})"
                                            class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-neutral-50">
                                        <div>
                                            <span class="font-medium">{{ $product->name }}</span>

                                            @if ($product->available_units >= Price::toUnits((string) $product->min_quantity, 3))
                                                <p class="mt-1 text-xs text-green-700">
                                                    Disponible: {{ Price::quantityLabel(
                                                        number_format($product->available_units / 1000, 3, '.', ''),
                                                        $product->unit_type
                                                    ) }}
                                                </p>
                                            @elseif ($product->available_units > 0)
                                                <p class="mt-1 text-xs text-amber-700">
                                                    Stock inferior a la cantidad mínima
                                                </p>
                                            @else
                                                <p class="mt-1 text-xs text-red-700">
                                                    Sin existencias disponibles
                                                </p>
                                            @endif
                                        </div>
                                        <span class="text-neutral-600">
                                            {{ Price::format(Price::grossCents($product)) }} / {{ Price::unitLabel($product) }}
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($search)) >= 2)
                        <p class="mt-3 text-sm text-neutral-500">No hay productos con esa búsqueda.</p>
                    @endif
                </div>

                {{-- Añadir el producto elegido --}}
                @if ($selected)
                    <div class="rounded-lg border-2 border-red-600 bg-white p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold">{{ $selected->name }}</h2>
                                <p class="mt-1 text-sm font-medium {{ $selectedAvailableUnits > 0 ? 'text-green-700' : 'text-red-700' }}">
                                    @if ($selectedAvailableUnits > 0)
                                        Disponible para añadir:
                                        {{ Price::quantityLabel(
                                            number_format($selectedAvailableUnits / 1000, 3, '.', ''),
                                            $selected->unit_type
                                        ) }}
                                    @else
                                        Sin existencias disponibles
                                    @endif
                                </p>
                                <p class="text-sm text-neutral-600">
                                    {{ Price::format(Price::grossCents($selected)) }} / {{ Price::unitLabel($selected) }} · IVA incluido
                                </p>
                            </div>
                            <button type="button" wire:click="cancelSelection" class="text-sm text-neutral-500 hover:underline">Cancelar</button>
                        </div>

                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            <label class="block">
                                <span class="block text-sm font-medium">
                                    {{ $selected->unit_type->value === 'kg' ? 'Peso (kg)' : 'Unidades' }}
                                </span>
                                <input
                                    type="text"
                                    inputmode="decimal"
                                    wire:model="addQuantity"
                                    wire:keydown.enter="addLine"
                                    autocomplete="off"
                                    class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-xl focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                                >
                                @error('addQuantity')
                                    <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                                @enderror
                            </label>

                            @if ($selected->preparationTypes->where('is_active', true)->isNotEmpty())
                                <label class="block">
                                    <span class="block text-sm font-medium">Preparación</span>
                                    <select wire:model="addPreparationId"
                                            class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                                        <option value="">Sin preparación</option>
                                        @foreach ($selected->preparationTypes->where('is_active', true) as $preparation)
                                            @php($extra = Price::grossFromNet((string) $preparation->extra_price_net, (string) $selected->vat_rate))
                                            <option value="{{ $preparation->id }}">
                                                {{ $preparation->name }}{{ $extra > 0 ? ' (+' . Price::format($extra) . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('addPreparationId')
                                        <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                                    @enderror
                                </label>
                            @endif

                            <label class="block {{ $selected->preparationTypes->where('is_active', true)->isNotEmpty() ? '' : 'sm:col-span-2' }}">
                                <span class="block text-sm font-medium">Nota</span>
                                <input type="text" wire:model="addNotes" maxlength="255" placeholder="Grosor 1 cm…"
                                       class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            </label>
                        </div>

                        <button type="button" wire:click="addLine"
                                @disabled($selectedAvailableUnits < Price::toUnits((string) $selected->min_quantity, 3))
                                class="mt-4 rounded-md bg-red-700 px-6 py-3 text-lg font-medium text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-40">
                            Añadir a la venta
                        </button>
                    </div>
                @endif

                {{-- Líneas de la venta --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-4">
                    <h2 class="text-lg font-bold">Venta actual</h2>

                    @if ($skipped > 0)
                        <p class="mt-2 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                            Hay {{ $skipped }} {{ $skipped === 1 ? 'línea que ya no está disponible' : 'líneas que ya no están disponibles' }} y no se cobrarán. Quita las líneas y vuelve a añadirlas.
                        </p>
                    @endif

                    @if (! $quote)
                        <p class="mt-3 text-neutral-500">Todavía no has añadido ningún producto.</p>
                    @else
                        <ul class="mt-3 divide-y divide-neutral-100">
                            @foreach ($quote['lines'] as $line)
                                <li wire:key="line-{{ $line['key'] }}" class="py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="font-medium">{{ $line['product']->name }}</p>
                                            <p class="text-sm text-neutral-600">
                                                @if ($line['preparation']) {{ $line['preparation']->name }} @endif
                                                @if ($line['item']->notes) · Nota: {{ $line['item']->notes }} @endif
                                            </p>
                                        </div>
                                        <p class="text-lg font-semibold">{{ Price::format($line['totals']['gross']) }}</p>
                                    </div>

                                    <div class="mt-2 flex items-center gap-3">
                                        <label class="flex items-center gap-2 text-sm text-neutral-600">
                                            {{ $line['product']->unit_type->value === 'kg' ? 'kg' : 'ud' }}
                                            <input
                                                type="text"
                                                inputmode="decimal"
                                                value="{{ Price::quantityInput((string) $line['item']->quantity) }}"
                                                wire:change="updateQuantity('{{ $line['key'] }}', $event.target.value)"
                                                class="w-24 rounded-md border border-neutral-300 px-2 py-1 text-base focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600"
                                            >
                                        </label>

                                        <button type="button" wire:click="removeLine('{{ $line['key'] }}')" class="text-sm text-red-700 hover:underline">Quitar</button>
                                    </div>

                                    @if (isset($lineErrors[$line['key']]))
                                        <p class="mt-1 text-sm text-red-700">{{ $lineErrors[$line['key']] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            {{-- ======================= DERECHA: totales y cobro ======================= --}}
            <aside class="space-y-4 lg:col-span-1">

                {{-- Totales --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-4">
                    <dl class="space-y-2 text-sm">
                        @if ($quote)
                            <div class="flex justify-between">
                                <dt class="text-neutral-600">Productos (IVA incl.)</dt>
                                <dd>{{ Price::format($quote['base_total']) }}</dd>
                            </div>

                            @if ($quote['discount_gross'] > 0)
                                <div class="flex justify-between text-green-700">
                                    <dt>Descuento</dt>
                                    <dd>−{{ Price::format($quote['discount_gross']) }}</dd>
                                </div>
                            @endif

                            <div class="flex justify-between text-xs text-neutral-500">
                                <dt>Base imponible</dt><dd>{{ Price::format($quote['net']) }}</dd>
                            </div>
                            <div class="flex justify-between text-xs text-neutral-500">
                                <dt>IVA</dt><dd>{{ Price::format($quote['vat']) }}</dd>
                            </div>
                        @endif

                        <div class="flex justify-between border-t border-neutral-200 pt-2 text-2xl font-bold">
                            <dt>Total</dt>
                            <dd>{{ Price::format($quote['total'] ?? 0) }}</dd>
                        </div>
                    </dl>
                </div>

                {{-- Descuento --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-4">
                    <h2 class="font-semibold">Código de descuento</h2>

                    @if ($discount)
                        <div class="mt-2 flex items-center justify-between rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">
                            <span>Código <strong>{{ $discount->code }}</strong> aplicado</span>
                            <button type="button" wire:click="removeDiscount" class="text-red-700 hover:underline">Quitar</button>
                        </div>
                    @else
                        <div class="mt-2 flex gap-2">
                            <input type="text" wire:model="discountCode" wire:keydown.enter="applyDiscount" autocomplete="off" placeholder="Código"
                                   class="w-full rounded-md border border-neutral-300 px-3 py-2 uppercase focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            <button type="button" wire:click="applyDiscount" class="rounded-md border border-neutral-300 px-4 py-2 hover:border-red-600">Aplicar</button>
                        </div>

                        @error('discountCode')
                            <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                        @enderror

                        @if ($discountError)
                            <p class="mt-2 text-sm text-red-700">{{ $discountError }}</p>
                        @endif
                    @endif
                </div>

                {{-- Facturación --}}
                @if ($quote)
                    <div class="rounded-lg border border-neutral-200 bg-white p-4">
                        <h2 class="font-semibold">Facturación</h2>

                        @if ($requiresFullInvoice)
                            <p class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                Es obligatorio emitir una factura completa
                                para ventas superiores a 3.000 €.
                            </p>
                        @else
                            <label class="mt-3 flex items-center gap-2 text-sm">
                                <input type="checkbox"
                                    wire:model.live="fullInvoice"
                                    class="rounded border-neutral-300 text-red-700 focus:ring-red-600">
                                Solicitar factura completa
                            </label>
                        @endif

                        @if ($fullInvoice || $requiresFullInvoice)
                            <div class="mt-4 space-y-3">
                                @foreach ([
                                    'legal_name' => 'Nombre completo o razón social',
                                    'tax_id' => 'NIF / CIF',
                                    'street' => 'Domicilio fiscal',
                                    'postal_code' => 'Código postal',
                                    'city' => 'Municipio',
                                    'province' => 'Provincia',
                                    'country' => 'País (código ISO)',
                                ] as $field => $label)
                                    <label class="block">
                                        <span class="block text-sm font-medium">
                                            {{ $label }}
                                        </span>

                                        <input type="text"
                                            wire:model.live.debounce.300ms="invoiceCustomer.{{ $field }}"
                                            autocomplete="off"
                                            class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">

                                        @error($field)
                                            <span class="mt-1 block text-sm text-red-700">
                                                {{ $message }}
                                            </span>
                                        @enderror
                                    </label>
                                @endforeach

                                @error('invoiceCustomer')
                                    <p class="text-sm text-red-700">{{ $message }}</p>
                                @enderror

                                @if ($invoiceCustomerValidated)
                                    <p class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">
                                        Datos fiscales validados correctamente.
                                    </p>
                                @else
                                    <button type="button"
                                            wire:click="validateInvoiceCustomer"
                                            wire:loading.attr="disabled"
                                            class="w-full rounded-md border border-neutral-300 px-4 py-2 text-sm font-medium hover:border-red-600 disabled:opacity-40">
                                        Validar datos fiscales
                                    </button>
                                @endif
                            </div>
                        @endif

                        @if (! $fullInvoice && ! $requiresFullInvoice)
                            <p class="mt-2 text-sm text-neutral-500">
                                Se emitirá una factura simplificada.
                            </p>
                        @endif
                    </div>
                @endif

                {{-- Cobro --}}
                <div class="rounded-lg border border-neutral-200 bg-white p-4">
                    <h2 class="font-semibold">Cobro</h2>

                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button type="button" wire:click="$set('paymentMethod', 'cash')"
                                class="rounded-md border px-3 py-3 text-lg font-medium {{ $paymentMethod === 'cash' ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-300 bg-white' }}">
                            Efectivo
                        </button>
                        <button type="button" wire:click="$set('paymentMethod', 'card_pos')"
                                class="rounded-md border px-3 py-3 text-lg font-medium {{ $paymentMethod === 'card_pos' ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-300 bg-white' }}">
                            Tarjeta
                        </button>
                    </div>
                    @error('paymentMethod')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror

                    @if ($paymentMethod === 'cash')
                        <label class="mt-4 block">
                            <span class="block text-sm font-medium">Efectivo entregado (€)</span>
                            <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="tendered" autocomplete="off" placeholder="Vacío = importe justo"
                                   class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-xl focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            @error('tendered')
                                <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                            @enderror
                        </label>

                        <div class="mt-2 flex flex-wrap gap-2">
                            <button type="button" wire:click="setExactAmount" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:border-red-600">Justo</button>
                            @foreach ([5, 10, 20, 50, 100] as $note)
                                <button type="button" wire:click="setTendered('{{ $note }}')" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:border-red-600">{{ $note }} €</button>
                            @endforeach
                        </div>

                        @if ($changeCents !== null)
                            <p class="mt-3 text-lg font-bold {{ $changeCents >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                {{ $changeCents >= 0 ? 'Cambio: ' . Price::format($changeCents) : 'Faltan ' . Price::format(-$changeCents) }}
                            </p>
                        @endif
                    @else
                        @if (($fullInvoice || $requiresFullInvoice) && ! $invoiceCustomerValidated)
                            <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                Valida los datos fiscales antes de cobrar en el datáfono.
                            </p>
                        @else
                            <p class="mt-3 text-sm text-neutral-600">
                                Cobra en el datáfono y confirma aquí la venta.
                            </p>
                        @endif
                    @endif

                    <div class="mt-4 grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="block text-sm font-medium">Código de empleado</span>
                            <input type="text" wire:model="employeeCode" autocomplete="off"
                                   class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg uppercase focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            @error('employeeCode')
                                <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                            @enderror
                        </label>

                        <label class="block">
                            <span class="block text-sm font-medium">PIN</span>
                            <input type="password" inputmode="numeric" maxlength="6" wire:model="pin" wire:keydown.enter="pay" autocomplete="off"
                                   class="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-lg tracking-widest focus:border-red-600 focus:outline-none focus:ring-1 focus:ring-red-600">
                            @error('pin')
                                <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                            @enderror
                        </label>
                    </div>

                    @error('lines')
                        <p class="mt-3 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror
                    @error('caja')
                        <p class="mt-3 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror

                    <button type="button" wire:click="pay" wire:loading.attr="disabled"
                            @disabled(! $quote || (($fullInvoice || $requiresFullInvoice) && ! $invoiceCustomerValidated))
                            class="mt-4 w-full rounded-md bg-red-700 px-4 py-4 text-xl font-bold text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-40">
                        Cobrar {{ Price::format($quote['total'] ?? 0) }}
                    </button>
                </div>
            </aside>
        </div>
    @endif
</div>