<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;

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
            ->where('status', TransactionStatus::Captured->value)
            ->latest('id')
            ->first();

        if ($payment === null) {
            throw ValidationException::withMessages([
                'status' => 'Este pedido no tiene un pago con tarjeta que reembolsar.',
            ]);
        }

        try {
            $refund = $this->stripe->refund($payment->provider_reference);
        } catch (ApiErrorException $e) {
            Log::error('Stripe: no se pudo reembolsar el pedido', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'status' => 'Stripe no ha podido hacer el reembolso. Inténtalo de nuevo o hazlo desde el panel de Stripe.',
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
            ]);
        });
    }
}