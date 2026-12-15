<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\TpvTerminal;
use App\Models\User;
use App\Support\Price;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// Ventas de mostrador de la tienda de este terminal, por día y empleado
class TpvSalesController extends Controller
{
    private const TIMEZONE = 'Europe/Madrid';

    public function index(Request $request): View
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        // Día en hora de Madrid (hoy por defecto) y empleado opcional
        $filters = validator($request->query(), [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'employee' => ['nullable', 'integer'],
        ])->valid();

        $date = $filters['date'] ?? now(self::TIMEZONE)->toDateString();
        $employeeId = isset($filters['employee']) ? (int) $filters['employee'] : null;

        // Se consulta en UTC, que es como se guardan las fechas
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, self::TIMEZONE);
        $from = $day->startOfDay()->utc();
        $to = $day->endOfDay()->utc();

        $base = Order::where('store_id', $terminal->store_id)
            ->where('channel', 'tpv')
            ->whereBetween('placed_at', [$from, $to])
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId));

        $sales = (clone $base)
            ->with([
                'employee',
                'payments',
                'invoices' => fn ($query) => $query->orderBy('issued_at')->orderBy('id'),
            ])
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $totalCents = Price::toUnits((string) (clone $base)->sum('total_gross'), 2);

        // Total cobrado por forma de pago (efectivo y tarjeta)
        $byMethod = DB::table('order_payments')
            ->join('orders', 'orders.id', '=', 'order_payments.order_id')
            ->where('orders.store_id', $terminal->store_id)
            ->where('orders.channel', 'tpv')
            ->whereBetween('orders.placed_at', [$from, $to])
            ->when($employeeId, fn ($query) => $query->where('orders.employee_id', $employeeId))
            ->where('order_payments.payment_type', 'payment')
            ->where('order_payments.status', 'captured')
            ->selectRaw('order_payments.payment_method AS method, COALESCE(SUM(order_payments.amount), 0) AS total')
            ->groupBy('order_payments.payment_method')
            ->pluck('total', 'method');

        return view('tpv.sales', [
            'terminal' => $terminal,
            'sales' => $sales,
            'date' => $date,
            'employeeId' => $employeeId,
            'employees' => User::where('role', UserRole::Employee->value)
                ->whereHas('stores', fn ($query) => $query->where('stores.id', $terminal->store_id))
                ->orderBy('name')
                ->get(),
            'totalCents' => $totalCents,
            'cashCents' => Price::toUnits((string) ($byMethod['cash'] ?? '0'), 2),
            'cardCents' => Price::toUnits((string) ($byMethod['card_pos'] ?? '0'), 2),
        ]);
    }
}