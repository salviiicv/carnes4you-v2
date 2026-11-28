<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

    public function show(Request $request, string $number): View
    {
        $order = $this->ownOrder($request, $number);

        $order->load(['items', 'store']);

        return view('orders.show', ['order' => $order]);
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