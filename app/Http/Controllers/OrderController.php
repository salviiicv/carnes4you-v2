<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\StripeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Stripe\Exception\ApiErrorException;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::where('user_id', $request->user()->id)
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('orders.index', ['orders' => $orders]);
    }

    public function show(Request $request, PaymentService $payments, StripeGateway $stripe, string $number): View
    {
        $order = $this->ownOrder($request, $number);

        // Al volver de Stripe se confirma el pago consultándolo directamente, sin esperar al aviso
        // (webhook). El resultado es el mismo y el código es idempotente.
        $sessionId = $request->query('session_id');

        if (is_string($sessionId)
            && str_starts_with($sessionId, 'cs_')
            && $order->fulfillment_status === FulfillmentStatus::PendingPayment) {
            try {
                $session = $stripe->retrieveSession($sessionId);

                // La sesión tiene que ser de este pedido
                if ((int) ($session->metadata['order_id'] ?? 0) === $order->id) {
                    $payments->handlePaidSession($session);
                    $order->refresh();
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $order->load([
            'items',
            'store',
            'invoices' => fn ($query) => $query
                ->orderBy('issued_at')
                ->orderBy('id'),
        ]);

        return view('orders.show', ['order' => $order]);
    }

    // Lleva al cliente a la pantalla de pago de Stripe
    public function pay(Request $request, PaymentService $payments, string $number): RedirectResponse
    {
        $order = $this->ownOrder($request, $number);

        try {
            $url = $payments->startCheckout($order);
        } catch (ApiErrorException | \RuntimeException $e) {
            Log::error('No se pudo iniciar el pago', ['order' => $order->order_number, 'error' => $e->getMessage()]);

            return redirect()->route('orders.show', $order->order_number)
                ->withErrors(['payment' => 'No hemos podido iniciar el pago. Inténtalo de nuevo en unos minutos.']);
        }

        return redirect()->away($url);
    }

    // El cliente cancela un pedido que todavía no ha pagado
    public function cancel(Request $request, OrderService $orders, string $number): RedirectResponse
    {
        $order = $this->ownOrder($request, $number);

        $cancelled = $orders->cancelUnpaid($order, $request->user(), 'Cancelado por el cliente');

        return redirect()->route('orders.show', $order->order_number)->with(
            'status',
            $cancelled ? 'Pedido cancelado.' : 'Este pedido ya no se puede cancelar.'
        );
    }

    // Un cliente solo ve sus propios pedidos; si no es suyo, 404
    private function ownOrder(Request $request, string $number): Order
    {
        return Order::where('user_id', $request->user()->id)
            ->where('order_number', $number)
            ->firstOrFail();
    }
}