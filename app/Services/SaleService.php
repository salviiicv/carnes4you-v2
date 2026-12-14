<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingCartItem;
use App\Models\TpvSession;
use App\Models\TpvTerminal;
use App\Models\User;
use App\Support\Price;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Registra una venta de mostrador. Todo ocurre en una transacción: o se guarda la venta
// completa (pedido, líneas, cobro e historial) o no se guarda nada.
class SaleService
{
    public function __construct(
        private CashRegisterService $cash,
        private PricingService $pricing,
        private DiscountService $discounts,
        private StockService $stock,
        private InvoiceService $invoices,
    ) {
    }

    // $rawLines viene de la pantalla de venta y NO es de fiar: se revalida todo.
    // Cada línea: ['product_id' => int, 'preparation_id' => ?int, 'quantity' => '0.500', 'notes' => ?string]
    // $tenderedCents solo se usa con efectivo (null = el cliente da el importe justo).
    public function complete(
        TpvTerminal $terminal,
        User $employee,
        array $rawLines,
        ?string $discountCode,
        string $method,
        ?int $tenderedCents,
        ?array $customer = null,
    ): Order {
        if (! in_array($method, ['cash', 'card_pos'], true)) {
            throw ValidationException::withMessages(['paymentMethod' => 'Elige cómo paga el cliente.']);
        }

        return DB::transaction(function () use ($terminal, $employee, $rawLines, $discountCode, $method, $tenderedCents, $customer) {
            // Se bloquea la caja: no se puede vender mientras alguien la cierra
            $current = $this->cash->currentSession($terminal);

            $session = $current === null
                ? null
                : TpvSession::whereKey($current->id)->lockForUpdate()->first();

            if ($session === null || $session->closed_at !== null) {
                throw ValidationException::withMessages(['caja' => 'No hay ninguna caja abierta.']);
            }

            $lines = $this->lines($rawLines);

            if ($lines === []) {
                throw ValidationException::withMessages(['lines' => 'La venta está vacía.']);
            }

            // Descuento: se vuelve a comprobar ahora y se reserva un uso
            $discount = null;

            if ($discountCode !== null && $discountCode !== '') {
                $baseTotal = $this->pricing->quote($lines, null)['total'];
                $discount = $this->discounts->find($discountCode, $baseTotal);
                $this->discounts->reserveUse($discount);
            }

            $quote = $this->pricing->quote($lines, $discount);

            if ($quote['total'] <= 0) {
                throw ValidationException::withMessages(['lines' => 'La venta no tiene importe.']);
            }

            if ($customer !== null || $quote['total'] > InvoiceService::SIMPLIFIED_LIMIT_CENTS) {
                $customer = $this->invoices->validateCustomer($customer);
            }

            // Efectivo: lo entregado tiene que cubrir el total; el cambio es la diferencia
            $given = null;
            $change = null;

            if ($method === 'cash') {
                $given = $tenderedCents ?? $quote['total'];

                if ($given < $quote['total']) {
                    throw ValidationException::withMessages(['tendered' => 'El efectivo entregado no cubre el total.']);
                }

                $change = $given - $quote['total'];
            }

            $now = now();

            // Una sola inserción con todos los datos (cliente: ninguno en mostrador)
            $order = new Order();
            $order->forceFill([
                'invoice_required' => true,
                'invoice_customer' => $customer,
                'order_number' => Order::nextOrderNumber(),
                'store_id' => $terminal->store_id,
                'user_id' => null,
                'employee_id' => $employee->id,
                'tpv_session_id' => $session->id,
                'channel' => OrderChannel::Tpv,
                'fulfillment_type' => FulfillmentType::Pickup,
                'payment_status' => OrderPaymentStatus::Paid,
                'fulfillment_status' => FulfillmentStatus::Completed,
                'discount_id' => $discount?->id,
                'discount_code' => $discount?->code,
                'discount_amount' => Price::centsToDecimal($quote['discount_gross']),
                'subtotal_net' => Price::centsToDecimal($quote['net']),
                'tax_amount' => Price::centsToDecimal($quote['vat']),
                'total_gross' => Price::centsToDecimal($quote['total']),
                'placed_at' => $now,
                'paid_at' => $now,
                'picked_up_at' => $now,
            ])->save();

            // Líneas: copia de producto, precio, IVA y coste en el momento de la venta
            $orderItems = [];

            foreach ($quote['lines'] as $line) {
                $item = $line['item'];
                $product = $line['product'];
                $preparation = $line['preparation'];

                $orderItems[] = $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_type' => $product->unit_type->value,
                    'preparation_type_id' => $preparation?->id,
                    'preparation_name' => $preparation?->name,
                    'preparation_price_net' => (string) ($preparation?->extra_price_net ?? '0'),
                    'notes' => $item->notes,
                    'quantity' => (string) $item->quantity,
                    'unit_price_net' => (string) $product->price_net,
                    'vat_rate' => (string) $product->vat_rate,
                    'cost_price' => $product->cost_price,
                    'discount_net' => Price::centsToDecimal($line['discount_net']),
                    'total_net' => Price::centsToDecimal($line['totals']['net']),
                    'total_vat' => Price::centsToDecimal($line['totals']['vat']),
                    'total_gross' => Price::centsToDecimal($line['totals']['gross']),
                ]);
            }

            usort(
                $orderItems,
                fn ($a, $b) => ($a->product_id <=> $b->product_id)
                    ?: ($a->id <=> $b->id),
            );

            foreach ($orderItems as $orderItem) {
                $this->stock->consumeForSale(
                    storeId: $terminal->store_id,
                    productId: $orderItem->product_id,
                    quantity: (string) $orderItem->quantity,
                    userId: $employee->id,
                    orderItemId: $orderItem->id,
                );
            }

            // El cobro, ligado a la caja de la jornada
            $order->payments()->create([
                'tpv_session_id' => $session->id,
                'payment_method' => $method,
                'payment_type' => 'payment',
                'status' => 'captured',
                'amount' => Price::centsToDecimal($quote['total']),
                'amount_tendered' => $given !== null ? Price::centsToDecimal($given) : null,
                'change_given' => $change !== null ? Price::centsToDecimal($change) : null,
                'paid_at' => $now,
            ]);

            // Rastro de estados
            $order->statusHistories()->create([
                'status_type' => 'payment',
                'from_status' => null,
                'to_status' => OrderPaymentStatus::Paid->value,
                'changed_by' => $employee->id,
                'note' => 'Cobro en mostrador',
            ]);

            $order->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => null,
                'to_status' => FulfillmentStatus::Completed->value,
                'changed_by' => $employee->id,
                'note' => 'Venta de mostrador',
            ]);

            $this->invoices->issueForOrder($order->id, $customer);

            return $order;
        });
    }

    // Convierte las líneas de la pantalla en líneas calculables, comprobándolas una a una.
    // Si algo no es válido (producto que ya no se vende, cantidad no permitida...), error.
    private function lines(array $rawLines): array
    {
        $ids = array_map(fn ($line) => (int) ($line['product_id'] ?? 0), $rawLines);

        $products = Product::visible()
            ->whereIn('id', $ids)
            ->with('preparationTypes')
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($rawLines as $raw) {
            $product = $products->get((int) ($raw['product_id'] ?? 0));

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => 'Un producto de la venta ya no está disponible. Quítalo e inténtalo de nuevo.',
                ]);
            }

            $quantity = Price::parseQuantity((string) ($raw['quantity'] ?? ''));

            if ($quantity === null || ! Price::isValidQuantity($product, $quantity)) {
                throw ValidationException::withMessages([
                    'lines' => 'La cantidad de «' . $product->name . '» no es válida.',
                ]);
            }

            $preparation = null;
            $preparationId = $raw['preparation_id'] ?? null;

            if ($preparationId !== null) {
                $preparation = $product->preparationTypes
                    ->where('is_active', true)
                    ->firstWhere('id', (int) $preparationId);

                if ($preparation === null) {
                    throw ValidationException::withMessages([
                        'lines' => 'Una preparación de «' . $product->name . '» ya no está disponible.',
                    ]);
                }
            }

            $notes = isset($raw['notes']) && trim((string) $raw['notes']) !== ''
                ? mb_substr(trim((string) $raw['notes']), 0, 255)
                : null;

            // Misma estructura que las líneas del carrito de la web (la usa PricingService)
            $lines[] = [
                'item' => new ShoppingCartItem(['quantity' => $quantity, 'notes' => $notes]),
                'product' => $product,
                'preparation' => $preparation,
            ];
        }

        return $lines;
    }
}