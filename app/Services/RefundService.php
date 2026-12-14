<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Support\Price;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\Refund;

class RefundService
{
    public function __construct(private StripeGateway $stripe)
    {
    }

    // Devuelve al cliente el pago completo de un pedido ya cobrado.
    // Si Stripe falla, lanza un error y no cambia nada.
    public function refundOrder(Order $order): void
    {
        $payment = $order->payments()
            ->where('provider', 'stripe')
            ->where('payment_type', 'payment')
            ->where('is_surplus', false)
            ->where('status', TransactionStatus::Captured->value)
            ->latest('id')
            ->first();

        if ($payment === null) {
            throw ValidationException::withMessages([
                'status' => 'Este pedido no tiene un pago con tarjeta que reembolsar.',
            ]);
        }

        try {
            $refund = $this->findExistingRefund($payment)
                ?? $this->stripe->refund($payment->provider_reference);
        } catch (ApiErrorException $e) {
            Log::error('Stripe: no se pudo reembolsar el pedido', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'status' => 'Stripe no ha podido hacer el reembolso. Inténtalo de nuevo o hazlo desde el panel de Stripe.',
            ]);
        }

        if ($refund->status !== 'succeeded') {
            Log::warning('Stripe: reembolso del pedido no confirmado', [
                'order' => $order->order_number,
                'refund' => $refund->id,
                'status' => $refund->status,
            ]);

            throw ValidationException::withMessages([
                'status' => 'Stripe todavía no ha confirmado el reembolso. Revisa su estado antes de continuar.',
            ]);
        }

        // Comprueba que el reembolso corresponde al pago completo del pedido.
        if ($refund->payment_intent !== $payment->provider_reference
            || (int) $refund->amount !== Price::toUnits((string) $payment->amount, 2)
            || strtolower((string) $refund->currency) !== config('stripe.currency')) {
            Log::error('Stripe: los datos del reembolso no coinciden con el pago del pedido', [
                'order' => $order->order_number,
                'payment_id' => $payment->id,
                'refund' => $refund->id,
            ]);

            throw ValidationException::withMessages([
                'status' => 'Los datos del reembolso no coinciden con el pago. Se requiere revisión manual.',
            ]);
        }

        DB::transaction(function () use ($order, $payment, $refund) {
            $payment->update(['status' => TransactionStatus::Refunded]);

            $order->payments()->create([
                'payment_method' => 'card_online',
                'payment_type' => 'refund',
                'status' => TransactionStatus::Captured->value,
                'amount' => (string) $payment->amount,
                'provider' => 'stripe',
                'provider_reference' => $refund->id,
                'paid_at' => now(),
                'is_surplus' => false,
            ]);
        });
    }

    // Busca un reembolso completo existente antes de solicitar uno nuevo
    private function findExistingRefund(OrderPayment $payment): ?Refund
    {
        $refunds = $this->stripe->listRefunds($payment->provider_reference);
        $expectedAmount = Price::toUnits((string) $payment->amount, 2);

        foreach ($refunds as $refund) {
            if (in_array($refund->status, ['failed', 'canceled'], true)) {
                continue;
            }

            if ($refund->status !== 'succeeded') {
                throw ValidationException::withMessages([
                    'status' => 'Existe un reembolso pendiente de confirmación en Stripe',
                ]);
            }

            if ($refund->payment_intent !== $payment->provider_reference
                || (int) $refund->amount !== $expectedAmount
                || strtolower((string) $refund->currency) !== config('stripe.currency')) {
                throw ValidationException::withMessages([
                    'status' => 'Existe un reembolso que requiere revisión manual.',
                ]);
            }

            return $refund;
        }

        return null;
    }
}