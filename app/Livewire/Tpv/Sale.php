<?php

namespace App\Livewire\Tpv;

use App\Models\Product;
use App\Models\ShoppingCartItem;
use App\Models\TpvTerminal;
use App\Services\CashRegisterService;
use App\Services\DiscountService;
use App\Services\InvoiceService;
use App\Services\PricingService;
use App\Services\SaleService;
use App\Services\StockService;
use App\Services\TpvAuthService;
use App\Services\TpvDeviceResolver;
use App\Support\Price;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

// Pantalla de venta del TPV.
// Las propiedades públicas viajan por el navegador y se pueden manipular, por eso aquí solo se
// guardan identificadores, cantidades y notas: los precios se calculan siempre en el servidor
// y al cobrar se revalida todo (SaleService).
class Sale extends Component
{
    // Búsqueda y producto elegido
    public string $search = '';
    public ?int $selectedProductId = null;
    public string $addQuantity = '';
    public string $addPreparationId = '';
    public string $addNotes = '';

    // Líneas de la venta: [key, product_id, preparation_id, quantity, notes]
    public array $lines = [];
    public array $lineErrors = [];

    // Descuento
    public string $discountCode = '';
    public ?string $appliedCode = null;

    // Cobro
    public string $paymentMethod = 'cash';
    public string $tendered = '';
    public string $employeeCode = '';
    public string $pin = '';

    //Facturación
    public bool $fullInvoice = false;

    #[\Livewire\Attributes\Locked]
    public bool $invoiceCustomerValidated = false;

    public array $invoiceCustomer = [
        'legal_name' => '',
        'tax_id' => '',
        'street' => '',
        'postal_code' => '',
        'city' => '',
        'province' => '',
        'country' => 'ES',
    ];

    // ------------------------------------------------------------ búsqueda

    // Intro en el buscador (el lector de códigos de barras la pulsa solo al terminar)
    public function submitSearch(): void
    {
        $term = trim($this->search);

        if ($term === '') {
            return;
        }

        $exact = Product::visible()
            ->where(fn ($query) => $query
                ->where('barcode', $term)
                ->orWhereRaw('lower(sku) = ?', [mb_strtolower($term)]))
            ->first();

        if ($exact !== null) {
            $this->selectProduct($exact->id);

            return;
        }

        $matches = $this->searchResults();

        if ($matches->count() === 1) {
            $this->selectProduct($matches->first()->id);
        }
    }

    public function selectProduct(int $productId): void
    {
        $product = Product::visible()->find($productId);

        if ($product === null) {
            return;
        }

        $this->selectedProductId = $product->id;
        $this->addQuantity = Price::quantityInput((string) $product->min_quantity);
        $this->addPreparationId = '';
        $this->addNotes = '';
        $this->search = '';
        $this->resetErrorBag();
    }

    public function cancelSelection(): void
    {
        $this->selectedProductId = null;
        $this->resetErrorBag();
    }

    // ------------------------------------------------------------ líneas

    public function addLine(): void
    {
        $this->resetErrorBag();

        $product = $this->selectedProductId !== null
            ? Product::visible()->with('preparationTypes')->find($this->selectedProductId)
            : null;

        if ($product === null) {
            return;
        }

        $quantity = Price::parseQuantity($this->addQuantity);

        if ($quantity === null || ! Price::isValidQuantity($product, $quantity)) {
            $this->addError('addQuantity', $this->quantityHint($product));

            return;
        }

        if (Price::toUnits($quantity, 3) > $this->remainingAvailableUnits($product)) {
            $this->addError(
                'addQuantity',
                'No hay suficientes existencias disponibles para añadir esa cantidad.'
            );

            return;
        }

        $preparationId = $this->addPreparationId !== '' ? (int) $this->addPreparationId : null;

        if ($preparationId !== null
            && ! $product->preparationTypes->where('is_active', true)->contains('id', $preparationId)) {
            $this->addError('addPreparationId', 'Esa preparación no está disponible.');

            return;
        }

        $notes = trim($this->addNotes) !== '' ? mb_substr(trim($this->addNotes), 0, 255) : null;

        // Si ya hay una línea igual (mismo producto, preparación y nota), se suma la cantidad
        foreach ($this->lines as $i => $line) {
            if ($line['product_id'] === $product->id
                && $line['preparation_id'] === $preparationId
                && ($line['notes'] ?? null) === $notes) {
                $sum = Price::addQuantities($line['quantity'], $quantity);

                if (! Price::isValidQuantity($product, $sum)) {
                    $this->addError('addQuantity', 'La cantidad total de esa línea no es válida para este producto.');

                    return;
                }

                $this->lines[$i]['quantity'] = $sum;
                $this->finishAdding();

                return;
            }
        }

        $this->lines[] = [
            'key' => (string) Str::uuid(),
            'product_id' => $product->id,
            'preparation_id' => $preparationId,
            'quantity' => $quantity,
            'notes' => $notes,
        ];

        $this->finishAdding();
    }

    public function updateQuantity(string $key, string $value): void
    {
        unset($this->lineErrors[$key]);

        foreach ($this->lines as $i => $line) {
            if ($line['key'] !== $key) {
                continue;
            }

            $product = Product::visible()->find($line['product_id']);
            $quantity = Price::parseQuantity($value);

            if ($product === null || $quantity === null || ! Price::isValidQuantity($product, $quantity)) {
                $this->lineErrors[$key] = $product ? $this->quantityHint($product) : 'Este producto ya no está disponible.';

                return;
            }

            if (Price::toUnits($quantity, 3) > $this->remainingAvailableUnits($product, $key)) {
                $this->lineErrors[$key] = 'No hay suficientes existencias disponibles para esa cantidad.';

                return;
            }

            $this->lines[$i]['quantity'] = $quantity;

            return;
        }
    }

    public function removeLine(string $key): void
    {
        $this->lines = array_values(array_filter($this->lines, fn ($line) => $line['key'] !== $key));
        unset($this->lineErrors[$key]);
    }

    // ------------------------------------------------------------ descuento

    public function applyDiscount(): void
    {
        $this->resetErrorBag('discountCode');

        $quoteLines = $this->buildQuoteLines();

        if ($quoteLines === []) {
            $this->addError('discountCode', 'Añade primero algún producto.');

            return;
        }

        try {
            $base = app(PricingService::class)->quote($quoteLines, null)['total'];
            $discount = app(DiscountService::class)->find($this->discountCode, $base);
        } catch (ValidationException $e) {
            $this->addError('discountCode', $e->errors()['discount_code'][0] ?? 'Ese código no se puede usar.');

            return;
        }

        $this->appliedCode = $discount->code;
        $this->discountCode = '';
    }

    public function removeDiscount(): void
    {
        $this->appliedCode = null;
    }

    // ------------------------------------------------------------ cobro

    public function setTendered(string $value): void
    {
        $this->tendered = $value;
    }

    // "Justo": el cliente entrega exactamente el total
    public function setExactAmount(): void
    {
        $quote = $this->currentQuote();

        if ($quote !== null) {
            $this->tendered = number_format($quote['total'] / 100, 2, ',', '');
        }
    }

    public function validateInvoiceCustomer(): void
    {
        $this->invoiceCustomerValidated = false;

        $this->resetErrorBag();

        $this->invoiceCustomer = app(InvoiceService::class)
            ->validateCustomer($this->invoiceCustomer);

        $this->invoiceCustomerValidated = true;
    }

    public function updatedInvoiceCustomer(): void
    {
        $this->invoiceCustomerValidated = false;
    }

    public function updatedFullInvoice(): void
    {
        $this->invoiceCustomerValidated = false;
    }

    public function pay(): mixed
    {
        $terminal = $this->terminal();

        $this->resetErrorBag();

        $this->validate(
            [
                'paymentMethod' => ['required', 'in:cash,card_pos'],
                'employeeCode' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
            ],
            [],
            ['paymentMethod' => 'forma de pago', 'employeeCode' => 'código de empleado', 'pin' => 'PIN'],
        );

        try {
            // 1. Quién cobra: código y PIN de un empleado de esta tienda
            $employee = app(TpvAuthService::class)->authenticate($terminal, $this->employeeCode, $this->pin);

            // 2. Efectivo entregado (vacío = importe justo)
            $tenderedCents = null;

            if ($this->paymentMethod === 'cash' && trim($this->tendered) !== '') {
                $tenderedCents = Price::parseMoney($this->tendered);

                if ($tenderedCents === null) {
                    throw ValidationException::withMessages(['tendered' => 'Escribe un importe válido, por ejemplo 20 o 12,50.']);
                }
            }

            $quote = $this->currentQuote();

            $requiresFullInvoice = $quote !== null
                && $quote['total'] > InvoiceService::SIMPLIFIED_LIMIT_CENTS;

            $customer = $this->fullInvoice || $requiresFullInvoice
                ? $this->invoiceCustomer
                : null;

            if ($customer !== null && ! $this->invoiceCustomerValidated) {
                throw ValidationException::withMessages([
                    'invoiceCustomer' => 'Debes validar los datos fiscales antes de cobrar.',
                ]);
            }

            // 3. La venta (revalida todo en el servidor)
            $order = app(SaleService::class)->complete(
                $terminal,
                $employee,
                $this->lines,
                $this->appliedCode,
                $this->paymentMethod,
                $tenderedCents,
                $customer,
            );
        } finally {
            // El PIN nunca se queda en la pantalla
            $this->pin = '';
        }

        return $this->redirectRoute('tpv.sale.ticket', ['number' => $order->order_number]);
    }

    // ------------------------------------------------------------ pantalla

    public function render()
    {
        $terminal = $this->terminal();
        $session = app(CashRegisterService::class)->currentSession($terminal);

        $quoteLines = $this->buildQuoteLines();

        // Descuento aplicado: se comprueba en cada pantalla por si ha dejado de valer
        $discount = null;
        $discountError = null;

        if ($this->appliedCode !== null && $quoteLines !== []) {
            try {
                $base = app(PricingService::class)->quote($quoteLines, null)['total'];
                $discount = app(DiscountService::class)->find($this->appliedCode, $base);
            } catch (ValidationException $e) {
                $this->appliedCode = null;
                $discountError = $e->errors()['discount_code'][0] ?? 'El descuento ya no se puede aplicar.';
            }
        }

        $quote = $quoteLines !== [] ? app(PricingService::class)->quote($quoteLines, $discount) : null;

        $requiresFullInvoice = $quote !== null
            && $quote['total'] > InvoiceService::SIMPLIFIED_LIMIT_CENTS;

        // Cambio a devolver (solo efectivo)
        $changeCents = null;

        if ($quote !== null && $this->paymentMethod === 'cash' && trim($this->tendered) !== '') {
            $given = Price::parseMoney($this->tendered);
            $changeCents = $given === null ? null : $given - $quote['total'];
        }

        $selected = $this->selectedProductId !== null
            ? Product::visible()->with('preparationTypes')->find($this->selectedProductId)
            : null;

        return view('livewire.tpv.sale', [
            'hasSession' => $session !== null,
            'results' => $this->searchResults(),
            'selected' => $selected,
            'selectedAvailableUnits' => $selected !== null
                ? $this->remainingAvailableUnits($selected)
                : 0,
            'quote' => $quote,
            'requiresFullInvoice' => $requiresFullInvoice,
            'discount' => $discount,
            'discountError' => $discountError,
            'changeCents' => $changeCents,
            'skipped' => count($this->lines) - count($quoteLines),
        ]);
    }

    // ------------------------------------------------------------ interno

    // El terminal de este equipo, comprobado de nuevo en cada acción
    private function terminal(): TpvTerminal
    {
        $terminal = app(TpvDeviceResolver::class)->resolve(request());

        abort_if($terminal === null, 403, 'Este equipo no está activado como terminal.');

        return $terminal;
    }

    private function searchResults(): Collection
    {
        $term = trim($this->search);

        if (mb_strlen($term) < 2) {
            return collect();
        }

        // Se escapan % y _ para que se busquen como texto normal
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';

        return Product::visible()
            ->where(fn ($query) => $query
                ->where('name', 'ilike', $like)
                ->orWhere('sku', 'ilike', $like)
                ->orWhere('barcode', $term))
                ->orderBy('name')
                ->limit(8)
                ->get()
                ->map(function (Product $product): Product {
                    $product->setAttribute(
                        'available_units',
                        $this->remainingAvailableUnits($product),
                    );

                    return $product;
                });
    }

    // Líneas calculables para mostrar. Las de productos que ya no se venden se saltan
    // (al cobrar, SaleService es estricto y da error).
    private function buildQuoteLines(): array
    {
        if ($this->lines === []) {
            return [];
        }

        $products = Product::visible()
            ->whereIn('id', array_column($this->lines, 'product_id'))
            ->with('preparationTypes')
            ->get()
            ->keyBy('id');

        $out = [];

        foreach ($this->lines as $line) {
            $product = $products->get($line['product_id']);

            if ($product === null) {
                continue;
            }

            $preparation = null;

            if ($line['preparation_id'] !== null) {
                $preparation = $product->preparationTypes
                    ->where('is_active', true)
                    ->firstWhere('id', $line['preparation_id']);

                if ($preparation === null) {
                    continue;
                }
            }

            $out[] = [
                'key' => $line['key'],
                'item' => new ShoppingCartItem(['quantity' => $line['quantity'], 'notes' => $line['notes']]),
                'product' => $product,
                'preparation' => $preparation,
            ];
        }

        return $out;
    }

    private function currentQuote(): ?array
    {
        $lines = $this->buildQuoteLines();

        if ($lines === []) {
            return null;
        }

        $discount = null;

        if ($this->appliedCode !== null) {
            try {
                $base = app(PricingService::class)->quote($lines, null)['total'];
                $discount = app(DiscountService::class)->find($this->appliedCode, $base);
            } catch (ValidationException) {
                $discount = null;
            }
        }

        return app(PricingService::class)->quote($lines, $discount);
    }

    private function finishAdding(): void
    {
        $this->selectedProductId = null;
        $this->addQuantity = '';
        $this->addPreparationId = '';
        $this->addNotes = '';
        $this->search = '';
    }

    private function availableQuantity(Product $product): string
    {
        return app(StockService::class)->availableQuantity(
            $this->terminal()->store_id,
            $product->id,
        );
    }

    private function remainingAvailableUnits(
        Product $product,
        ?string $excludeKey = null,
    ): int {
        $available = Price::toUnits(
            $this->availableQuantity($product),
            3,
        );

        foreach ($this->lines as $line) {
            if ((int) $line['product_id'] !== $product->id) {
                continue;
            }

            if ($excludeKey !== null && $line['key'] === $excludeKey) {
                continue;
            }

            $available -= Price::toUnits(
                (string) $line['quantity'],
                3,
            );
        }

        return max(0, $available);
    }

    private function quantityHint(Product $product): string
    {
        $min = Price::quantityLabel((string) $product->min_quantity, $product->unit_type);
        $step = Price::quantityLabel((string) $product->step_quantity, $product->unit_type);

        return "Elige una cantidad desde {$min}, de {$step} en {$step}.";
    }
}