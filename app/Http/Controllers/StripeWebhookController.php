<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use App\Services\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeGateway $stripe, PaymentService $payments): Response
    {
        // 1. Solo se acepta lo que viene firmado por Stripe
        try {
            $event = $stripe->constructEvent($request->getContent(), $request->header('Stripe-Signature'));
        } catch (SignatureVerificationException | UnexpectedValueException $e) {
            Log::warning('Stripe: aviso rechazado (firma no válida)', ['error' => $e->getMessage()]);

            return response('Firma no válida', 400);
        }

        // 2. Cada aviso se procesa una sola vez (Stripe puede repetirlos)
        DB::table('webhook_events')->insertOrIgnore([
            'provider' => 'stripe',
            'event_id' => $event->id,
            'event_type' => $event->type,
            'created_at' => now(),
        ]);

        $alreadyProcessed = DB::table('webhook_events')
            ->where('provider', 'stripe')
            ->where('event_id', $event->id)
            ->whereNotNull('processed_at')
            ->exists();

        if ($alreadyProcessed) {
            return response('OK');
        }

        // 3. Si esto falla, devuelve un error 500 y Stripe lo reintenta más tarde
        $payments->handleEvent($event);

        DB::table('webhook_events')
            ->where('provider', 'stripe')
            ->where('event_id', $event->id)
            ->update(['processed_at' => now()]);

        return response('OK');
    }
}