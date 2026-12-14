<?php

namespace App\Services;

use App\Enums\CartStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Models\ShoppingCart;
use App\Models\Store;
use App\Models\User;
use App\Support\Price;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    // Total mínimo para poder pagar online (Stripe no admite menos de 0,50 €)
    private const MIN_TOTAL_CENTS = 50;

    public function __construct(
        private CartService $carts,
        private PricingService $pricing,
        private DiscountService $discounts,
        private PaymentService $payments,
        private StockService $stock,
        private InvoiceService $invoices,
    ) {
    }

    // Convierte el carrito del usuario en un pedido online con recogida, pendiente de pago.
    // Todo ocurre en una transacción: o se crea el pedido completo o no se crea nada.
    public function place(
        User $user,
        int $storeId,
        ?string $discountCode,
        ?string $notes,
        ?array $customer = null,
    ): Order {
        return DB::transaction(function () use ($user, $storeId, $discountCode, $notes, $customer) {
            $cart = $this->carts->activeFor($user);

            // Se bloquea el carrito: si el formulario se envía dos veces, el segundo envío ya lo encuentra convertido
            $cart = ShoppingCart::whereKey($cart->id)->where('status', 'active')->lockForUpdate()->firstOrFail();

            $summary = $this->carts->summary($cart);

            if (count($summary['lines']) === 0) {
                throw ValidationException::withMessages(['cart' => 'Tu carrito está vacío.']);
            }

            if ($summary['has_unavailable']) {
                throw ValidationException::withMessages(['cart' => 'Quita del carrito los productos que ya no están disponibles.']);
            }

            $store = Store::where('is_active', true)->find($storeId);

            if ($store === null) {
                throw ValidationException::withMessages(['store_id' => 'Elige una tienda para recoger el pedido.']);
            }

            $lines = $summary['lines'];

            // Descuento: se vuelve a comprobar ahora y se reserva un uso
            $discount = null;

            if ($discountCode !== null && $discountCode !== '') {
                $baseTotal = $this->pricing->quote($lines, null)['total'];
                $discount = $this->discounts->find($discountCode, $baseTotal);
                $this->discounts->reserveUse($discount);
            }

            $quote = $this->pricing->quote($lines, $discount);

            if ($quote['total'] < self::MIN_TOTAL_CENTS) {
                throw ValidationException::withMessages([
                    'cart' => 'El total del pedido debe ser de al menos ' . Price::format(self::MIN_TOTAL_CENTS) . ' para poder pagarlo online.',
                ]);
            }

            if ($customer !== null || $quote['total'] > InvoiceService::SIMPLIFIED_LIMIT_CENTS) {
                $customer = $this->invoices->validateCustomer($customer);
            }

            $now = now();

            $order = Order::create([
                'order_number' => Order::nextOrderNumber(),
                'store_id' => $store->id,
                'user_id' => $user->id,
                'channel' => OrderChannel::Online,
                'fulfillment_type' => FulfillmentType::Pickup,
                'payment_status' => OrderPaymentStatus::Unpaid,
                'fulfillment_status' => FulfillmentStatus::PendingPayment,

                // Copia de los datos del cliente en el momento de comprar
                'customer_name' => trim($user->name . ' ' . $user->surname),
                'customer_phone' => $user->phone,
                'customer_email' => $user->email,
                'invoice_customer' => $customer,
                'invoice_required' => true,

                'discount_id' => $discount?->id,
                'discount_code' => $discount?->code,
                'discount_amount' => Price::centsToDecimal($quote['discount_gross']),

                'subtotal_net' => Price::centsToDecimal($quote['net']),
                'tax_amount' => Price::centsToDecimal($quote['vat']),
                'total_gross' => Price::centsToDecimal($quote['total']),

                'customer_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'placed_at' => $now,
                'payment_expires_at' => $now->copy()->addMinutes(Settings::int('online_payment_minutes', 30)),
            ]);

            // Líneas: copia de producto, precio, IVA y coste en el momento de comprar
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
                fn ($a, $b) =>
                    ($a->product_id <=> $b->product_id)
                    ?: ($a->id <=> $b->id)
            );

            foreach ($orderItems as $orderItem) {
                $this->stock->reserveForOrderItem(
                    storeId: $store->id,
                    productId: $orderItem->product_id,
                    quantity: (string) $orderItem->quantity,
                    orderItemId: $orderItem->id,
                );
            }

            // Rastro de estados
            $order->statusHistories()->create([
                'status_type' => 'payment',
                'from_status' => null,
                'to_status' => OrderPaymentStatus::Unpaid->value,
                'changed_by' => $user->id,
                'note' => 'Pedido creado',
            ]);

            $order->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => null,
                'to_status' => FulfillmentStatus::PendingPayment->value,
                'changed_by' => $user->id,
                'note' => 'Pedido creado',
            ]);

            // El carrito ya no es el activo: el cliente empezará otro
            $cart->forceFill(['status' => CartStatus::Converted])->save();

            return $order;
        });
    }

    // Cancela un pedido que sigue sin pagar (lo pide el cliente o caduca el plazo).
    // Devuelve false si el pedido ya no está en ese estado.
    public function cancelUnpaid(Order $order, ?User $by, string $note): bool
    {
        $cancelled = DB::transaction(function () use ($order, $by, $note) {
            // Se bloquea el pedido: si a la vez llega el pago, solo gana uno de los dos
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null
                || $locked->fulfillment_status !== FulfillmentStatus::PendingPayment
                || $locked->payment_status !== OrderPaymentStatus::Unpaid) {
                return false;
            }

            $locked->forceFill([
                'fulfillment_status' => FulfillmentStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            $locked->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => FulfillmentStatus::PendingPayment->value,
                'to_status' => FulfillmentStatus::Cancelled->value,
                'changed_by' => $by?->id,
                'note' => $note,
            ]);

            if ($locked->discount_id !== null) {
                $this->discounts->releaseUse($locked->discount_id);
            }

            $orderItems = $locked->items()
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            foreach ($orderItems as $orderItem) {
                $this->stock->releaseForOrderItem($orderItem->id);
            }

            return true;
        });

        // Ya fuera de la transacción: se cierra la pantalla de pago que pudiera estar abierta
        if ($cancelled) {
            $this->payments->expirePendingSession($order);
        }

        return $cancelled;
    }
}