<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\TransactionStatus;
use App\Mail\OrderReceived;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Support\Price;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Refund;
use Throwable;

class PaymentService
{
    // Stripe no admite cobros de menos de 0,50 €
    private const MIN_AMOUNT_CENTS = 50;

    public function __construct(private StripeGateway $stripe, private InvoiceService $invoices)
    {
    }

    // Prepara el pago de un pedido y devuelve la dirección de la pantalla de pago de Stripe
    public function startCheckout(Order $order): string
    {
        $order->refresh();

        if ($order->fulfillment_status !== FulfillmentStatus::PendingPayment
            || $order->payment_status !== OrderPaymentStatus::Unpaid
            || $order->payment_expires_at === null
            || $order->payment_expires_at->isPast()) {
            throw ValidationException::withMessages(['payment' => 'Este pedido ya no se puede pagar.']);
        }

        $amount = Price::toUnits((string) $order->total_gross, 2);

        if ($amount < self::MIN_AMOUNT_CENTS) {
            throw ValidationException::withMessages(['payment' => 'El importe mínimo para pagar online es de 0,50 €.']);
        }

        // Si ya hay una pantalla de pago abierta se reutiliza, así el cliente no puede pagar dos veces
        $pending = $order->payments()
            ->where('provider', 'stripe')
            ->where('status', TransactionStatus::Pending->value)
            ->latest('id')
            ->first();

        if ($pending !== null) {
            try {
                $existing = $this->stripe->retrieveSession($pending->provider_reference);

                if ($existing->status === 'open' && $existing->url) {
                    return $existing->url;
                }

                // Ya la pagó y el aviso aún no se había procesado
                if ($existing->status === 'complete') {
                    $this->handlePaidSession($existing);

                    throw ValidationException::withMessages(['payment' => 'Este pedido ya está pagado.']);
                }
            } catch (ApiErrorException $e) {
                Log::warning('Stripe: no se pudo consultar la sesión de pago', ['error' => $e->getMessage()]);
            }

            $pending->update(['status' => TransactionStatus::Failed]);
        }

        $pedido = route('orders.show', $order->order_number);

        // {CHECKOUT_SESSION_ID} lo sustituye Stripe: tiene que ir tal cual, sin codificar
        $session = $this->stripe->createCheckoutSession(
            $order,
            $amount,
            $pedido . '?pago=ok&session_id={CHECKOUT_SESSION_ID}',
            $pedido . '?pago=cancelado',
        );

        $order->payments()->create([
            'payment_method' => 'card_online',
            'payment_type' => 'payment',
            'status' => TransactionStatus::Pending->value,
            'amount' => Price::centsToDecimal($amount),
            'provider' => 'stripe',
            'provider_reference' => $session->id,
        ]);

        return $session->url;
    }

    // Atiende un aviso de Stripe
    public function handleEvent(Event $event): void
    {
        $object = $event->data->object;

        match ($event->type) {
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded' => $this->handlePaidSession($object),
            'checkout.session.expired' => $this->markSessionFailed($object),
            default => null,
        };
    }

    // Da el pedido por pagado. Se llama desde el aviso de Stripe y desde la página a la que vuelve
    // el cliente; es idempotente: si ya estaba procesado, no hace nada.
    public function handlePaidSession(Session $session): void
    {
        if ($session->payment_status !== 'paid') {
            return;
        }

        $orderId = (int) ($session->metadata['order_id'] ?? 0);
        $paymentIntent = is_string($session->payment_intent) ? $session->payment_intent : null;

        $received = null;       // pedido pagado ahora: hay que avisar al cliente
        $invoiceRetry = null;
        $refundPaymentId = null; // pago que llegó tarde o repetido: hay que reembolsarlo

        DB::transaction(function () use ($session, $orderId, $paymentIntent, &$received, &$refundPaymentId, &$invoiceRetry) {
            // Se bloquea el pedido: aviso y página de vuelta pueden llegar a la vez
            $order = Order::whereKey($orderId)->lockForUpdate()->first();

            if ($order === null) {
                Log::error('Stripe: pago de un pedido que no existe', ['session' => $session->id]);

                return;
            }

            // Antes de dar nada por pagado se comprueba que el importe y la moneda son los del pedido
            $expected = Price::toUnits((string) $order->total_gross, 2);

            if ((int) $session->amount_total !== $expected
                || strtolower((string) $session->currency) !== config('stripe.currency')) {
                Log::error('Stripe: el importe o la moneda no coinciden con el pedido', [
                    'order' => $order->order_number,
                    'session' => $session->id,
                ]);

                return;
            }

            $payment = $order->payments()
                ->where('provider', 'stripe')
                ->where(fn ($query) => $query
                    ->where('provider_reference', $session->id)
                    ->orWhere('provider_reference', $paymentIntent))
                ->lockForUpdate()
                ->first();

            // Si el cobro ya se procesó, solo se recupera la factura del pago legítimo
            if ($payment !== null && in_array($payment->status, [TransactionStatus::Captured, TransactionStatus::Refunded], true)) {
                if ($payment->status === TransactionStatus::Captured
                    && ! $payment->is_surplus
                    && $order->payment_status === OrderPaymentStatus::Paid
                    && $order->invoice_required) {
                    $invoiceRetry = $order;
                }

                return;
            }

            if ($payment === null) {
                $payment = $order->payments()->create([
                    'payment_method' => 'card_online',
                    'payment_type' => 'payment',
                    'status' => TransactionStatus::Pending->value,
                    'amount' => Price::centsToDecimal($expected),
                    'provider' => 'stripe',
                    'provider_reference' => $session->id,
                ]);
            }

            // Se comprueba si el pedido todavía admite el cobro.
            $isWaiting = $order->fulfillment_status === FulfillmentStatus::PendingPayment
                && $order->payment_status === OrderPaymentStatus::Unpaid;

            // Se confirma el cobro y se registra si es legítimo o sobrante.
            $payment->update([
                'status' => TransactionStatus::Captured,
                'paid_at' => now(),
                'provider_reference' => $paymentIntent ?? $session->id,
                'is_surplus' => ! $isWaiting,
            ]);

            if (! $isWaiting) {
                // El pedido ya estaba cancelado o pagado: este cobro sobra y se devolverá
                $refundPaymentId = $payment->id;

                return;
            }

            $order->forceFill([
                'payment_status' => OrderPaymentStatus::Paid,
                'fulfillment_status' => FulfillmentStatus::Received,
                'paid_at' => now(),
            ])->save();

            $order->statusHistories()->create([
                'status_type' => 'payment',
                'from_status' => OrderPaymentStatus::Unpaid->value,
                'to_status' => OrderPaymentStatus::Paid->value,
                'note' => 'Pago con tarjeta recibido',
            ]);

            $order->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => FulfillmentStatus::PendingPayment->value,
                'to_status' => FulfillmentStatus::Received->value,
                'note' => 'Pedido recibido',
            ]);

            $received = $order;
        });

        // Fuera de la transacción: si falla el correo o el reembolso, el pago ya está guardado
        if ($received !== null) {
            $this->issueInvoice($received);

            $this->sendReceivedEmail($received);
        }

        if ($invoiceRetry !== null) {
            $this->issueInvoice($invoiceRetry);
        }

        if ($refundPaymentId !== null) {
            $this->refundPayment($refundPaymentId);
        }
    }

    // La pantalla de pago caducó sin pagarse
    private function markSessionFailed(Session $session): void
    {
        OrderPayment::query()
            ->where('provider', 'stripe')
            ->where('provider_reference', $session->id)
            ->where('status', TransactionStatus::Pending->value)
            ->update(['status' => TransactionStatus::Failed->value]);
    }

    // Se llama cuando un pedido sin pagar se cancela: cierra la pantalla de pago abierta
    public function expirePendingSession(Order $order): void
    {
        $pending = $order->payments()
            ->where('provider', 'stripe')
            ->where('status', TransactionStatus::Pending->value)
            ->get();

        foreach ($pending as $payment) {
            try {
                $this->stripe->expireSession($payment->provider_reference);
            } catch (ApiErrorException $e) {
                // Si ya estaba pagada o cerrada no se puede expirar; si llega un pago, se reembolsará
                Log::warning('Stripe: no se pudo cerrar la sesión de pago', ['error' => $e->getMessage()]);
            }

            $payment->update(['status' => TransactionStatus::Failed]);
        }
    }

    // Reembolsa un cobro que sobra (pedido ya cancelado o ya pagado)
    private function refundPayment(int $paymentId): void
    {
        $payment = OrderPayment::find($paymentId);

        // Solo se pueden reembolsar cobros sobrantes confirmados.
        if ($payment === null
            || ! $payment->is_surplus
            || $payment->payment_type->value !== 'payment'
            || $payment->status !== TransactionStatus::Captured) {
            return;
        }

        try {
            $refund = $this->stripe->refund($payment->provider_reference);
        } catch (ApiErrorException $e) {
            // Hay que devolver el dinero a mano desde el panel de Stripe
            Log::critical('Stripe: NO se pudo reembolsar un cobro que sobra', [
                'payment_id' => $payment->id,
                'reference' => $payment->provider_reference,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        if ($refund->status !== 'succeeded') {
            Log::warning('Stripe: reembolso de un cobro sobrante no confirmado', [
                'payment_id' => $payment->id,
                'refund' => $refund->id,
                'status' => $refund->status,
            ]);

            return;
        }

        $this->recordSurplusRefund($payment, $refund);
    }

    // Consulta en Stripe si un cobro sobrante ya ha sido reembolsado
    public function reconcileSurplusRefund(int $paymentId): bool
    {
        $payment = OrderPayment::findOrFail($paymentId);

        if (! $payment->is_surplus
            || $payment->payment_type->value !== 'payment'
            || $payment->status !== TransactionStatus::Captured) {
            return false;
        }

        $refunds = $this->stripe->listRefunds(
            $payment->provider_reference
        );

        foreach ($refunds as $refund) {
            if ($refund->status === 'succeeded'
                && $refund->payment_intent === $payment->provider_reference
                && (int) $refund->amount === Price::toUnits((string) $payment->amount, 2)
                && strtolower((string) $refund->currency) === config('stripe.currency')) {
                $this->recordSurplusRefund($payment, $refund);

                return true;
            }
        }

        return false;
    }

    // Registra la devolución confirmada de un cobro sobrante
    private function recordSurplusRefund(OrderPayment $payment, Refund $refund): void
    {
        // Solo se registran reembolsos completos, confirmados y asociados al cobro.
        if ($refund->status !== 'succeeded'
            || $refund->payment_intent !== $payment->provider_reference
            || (int) $refund->amount !== Price::toUnits((string) $payment->amount, 2)
            || strtolower((string) $refund->currency) !== config('stripe.currency')) {
            Log::error('Stripe: los datos del reembolso sobrante no coinciden con el cobro', [
                'payment_id' => $payment->id,
                'refund' => $refund->id,
            ]);

            throw ValidationException::withMessages([
                'payment' => 'No se ha podido validar el reembolso del cobro sobrante.',
            ]);
        }

        DB::transaction(function () use ($payment, $refund) {
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            // Se bloquea el pago para evitar registrar dos veces el mismo reembolso.
            $payment = OrderPayment::whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $payment->is_surplus
                || $payment->payment_type->value !== 'payment'
                || $payment->status !== TransactionStatus::Captured) {
                return;
            }

            $payment->update(['status' => TransactionStatus::Refunded]);

            $order->payments()->create([
                'payment_method' => 'card_online',
                'payment_type' => 'refund',
                'status' => TransactionStatus::Captured->value,
                'amount' => (string) $payment->amount,
                'provider' => 'stripe',
                'provider_reference' => $refund->id,
                'paid_at' => now(),
                'is_surplus' => true,
            ]);

            // Pedido cancelado que se pagó tarde: queda como reembolsado.
            // Si el pedido ya estaba pagado con otro cobro, su estado de pago no cambia.
            if ($order->payment_status === OrderPaymentStatus::Unpaid) {
                $order->forceFill(['payment_status' => OrderPaymentStatus::Refunded])->save();

                $order->statusHistories()->create([
                    'status_type' => 'payment',
                    'from_status' => OrderPaymentStatus::Unpaid->value,
                    'to_status' => OrderPaymentStatus::Refunded->value,
                    'note' => 'Pago recibido con el pedido ya cancelado: reembolsado',
                ]);
            }
        });
    }

    private function issueInvoice(Order $order): void
    {
        if (! $order->invoice_required) {
            return;
        }

        try {
            $this->invoices->issueForOrder(
                $order->id,
                $order->invoice_customer,
            );
        } catch (Throwable $e) {
            Log::error('No se pudo emitir la factura del pedido', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function sendReceivedEmail(Order $order): void
    {
        if ($order->customer_email === null) {
            return;
        }

        try {
            Mail::to($order->customer_email)->send(new OrderReceived($order->load(['items', 'store'])));
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el email de pedido recibido', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}