<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\TpvTerminal;
use App\Services\OrderStatusService;
use App\Services\TpvAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

// Pedidos online de la tienda, gestionados desde el mostrador.
// Cada acción pide el código y el PIN del empleado y usa el mismo servicio que el panel de la tienda.
class TpvOrderController extends Controller
{
    public function __construct(
        private TpvAuthService $auth,
        private OrderStatusService $statuses,
    ) {
    }

    // Pedidos pagados que todavía hay que preparar, tener listos o entregar
    public function index(Request $request): View
    {
        $terminal = $this->terminal($request);

        $orders = Order::with('items')
            ->where('store_id', $terminal->store_id)
            ->where('channel', 'online')
            ->whereIn('fulfillment_status', [
                FulfillmentStatus::Received->value,
                FulfillmentStatus::Preparing->value,
                FulfillmentStatus::Ready->value,
            ])
            ->orderBy('placed_at')
            ->get();

        return view('tpv.orders', [
            'terminal' => $terminal,
            'orders' => $orders,
        ]);
    }

    public function update(Request $request, string $number): RedirectResponse
    {
        $terminal = $this->terminal($request);

        // Solo pedidos online de esta tienda
        $order = Order::where('order_number', $number)
            ->where('channel', 'online')
            ->where('store_id', $terminal->store_id)
            ->firstOrFail();

        // Cada pedido tiene su propia "bolsa" de errores, para que no salgan en los demás
        $bag = 'order_' . $order->id;

        try {
            $data = $request->validate([
                'action' => ['required', 'in:prepare,ready,deliver'],
                'employee_code' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
            ]);

            $employee = $this->auth->authenticate($terminal, $data['employee_code'], $data['pin']);

            $message = match ($data['action']) {
                'prepare' => $this->done($this->statuses->startPreparing($order, $employee), 'en preparación'),
                'ready' => $this->done($this->statuses->markReady($order, $employee), 'listo: se ha avisado al cliente por email'),
                'deliver' => $this->done($this->statuses->markCompleted($order, $employee), 'entregado'),
            };
        } catch (ValidationException $e) {
            throw $e->errorBag($bag);
        }

        return redirect()->route('tpv.orders')->with('status', $message);
    }

    private function done(Order $order, string $text): string
    {
        return 'Pedido ' . $order->order_number . ' ' . $text . '.';
    }

    private function terminal(Request $request): TpvTerminal
    {
        return $request->attributes->get('tpv_terminal');
    }
}