<?php

namespace App\Services;

use App\Models\Order;
use RuntimeException;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Refund;
use Stripe\StripeClient;
use Stripe\Webhook;

// Toda la comunicación con Stripe pasa por aquí
class StripeGateway
{
    private ?StripeClient $client = null;

    // Crea la pantalla de pago de un pedido (importe en céntimos)
    public function createCheckoutSession(Order $order, int $amountCents, string $successUrl, string $cancelUrl): Session
    {
        $metadata = [
            'order_id' => (string) $order->id,
            'order_number' => $order->order_number,
        ];

        return $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'locale' => 'es',
            'client_reference_id' => $order->order_number,
            'customer_email' => $order->customer_email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('stripe.currency'),
                    'unit_amount' => $amountCents,
                    'product_data' => ['name' => 'Pedido ' . $order->order_number . ' · carnes4you'],
                ],
            ]],
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);
    }

    public function retrieveSession(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId);
    }

    // Cierra una pantalla de pago que sigue abierta
    public function expireSession(string $sessionId): void
    {
        $this->client()->checkout->sessions->expire($sessionId);
    }

    // Reembolsa un pago completo
    public function refund(string $paymentIntentId): Refund
    {
        return $this->client()->refunds->create(
            [
                'payment_intent' => $paymentIntentId,
            ],
            [
                'idempotency_key' => 'full-refund-'.$paymentIntentId,
            ],
        );
    }

    // Consulta todos los reembolsos asociados a un pago de Stripe
    public function listRefunds(string $paymentIntentId): array
    {
        $refunds = [];

        $collection = $this->client()->refunds->all([
            'payment_intent' => $paymentIntentId,
            'limit' => 100,
        ]);

        foreach ($collection->autoPagingIterator() as $refund) {
            $refunds[] = $refund;
        }

        return $refunds;
    }

    // Comprueba la firma del aviso y lo convierte en un evento.
    // Lanza una excepción si el aviso no viene de Stripe.
    public function constructEvent(string $payload, ?string $signature): Event
    {
        return Webhook::constructEvent(
            $payload,
            (string) $signature,
            (string) config('stripe.webhook_secret'),
        );
    }

    private function client(): StripeClient
    {
        if ($this->client === null) {
            $secret = config('stripe.secret');

            if (! $secret) {
                throw new RuntimeException('Falta STRIPE_SECRET en el archivo .env.');
            }

            $this->client = new StripeClient($secret);
        }

        return $this->client;
    }
}