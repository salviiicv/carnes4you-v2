<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\TpvSession;
use App\Models\TpvTerminal;
use App\Services\CashRegisterService;
use App\Support\DeviceToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TpvController extends Controller
{
    // Minutos que dura la cookie del equipo: 5 años
    private const DEVICE_COOKIE_MINUTES = 60 * 24 * 365 * 5;

    public function activateForm(): View
    {
        return view('tpv.activate');
    }

    // Registra este equipo como un terminal, con el código que generó el administrador
    public function activate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
        ]);

        $token = trim($data['token']);

        $terminal = TpvTerminal::with('store')
            ->where('device_token_hash', DeviceToken::hash($token))
            ->where('is_active', true)
            ->first();

        if ($terminal === null || $terminal->store === null || ! $terminal->store->is_active) {
            throw ValidationException::withMessages([
                'token' => 'El código no es válido o el terminal está desactivado.',
            ]);
        }

        // La cookie se cifra sola (middleware de cookies) y no la puede leer JavaScript
        Cookie::queue(cookie(
            name: 'tpv_device',
            value: $token,
            minutes: self::DEVICE_COOKIE_MINUTES,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        ));

        return redirect()->route('tpv');
    }

    // Pantalla inicial: estado de la caja y operaciones
    public function home(Request $request, CashRegisterService $cash): View
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        $session = $cash->currentSession($terminal);

        // Aviso de caja olvidada: abierta desde un día anterior
        $overnight = $session !== null
            && $session->opened_at->timezone('Europe/Madrid')->toDateString() < now('Europe/Madrid')->toDateString();

        return view('tpv.home', [
            'terminal' => $terminal,
            'session' => $session,
            'overnight' => $overnight,
            'totals' => $session ? $cash->totals($session) : null,
            'movements' => $session
                ? $session->cashMovements()->with('user')->latest('id')->limit(20)->get()
                : collect(),
            'sales' => $session
                ? Order::where('tpv_session_id', $session->id)->latest('id')->limit(10)->get()
                : collect(),
            'lastClosed' => TpvSession::where('tpv_terminal_id', $terminal->id)
                ->whereNotNull('closed_at')
                ->latest('closed_at')
                ->first(),
        ]);
    }

    // Pantalla de venta (el componente Livewire hace el trabajo)
    public function sale(Request $request, CashRegisterService $cash): View|RedirectResponse
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        if ($cash->currentSession($terminal) === null) {
            return redirect()->route('tpv')->with('status', 'Abre la caja para poder vender.');
        }

        return view('tpv.sale', ['terminal' => $terminal]);
    }

    // Ticket de una venta de mostrador de esta tienda
    public function ticket(Request $request, string $number): View
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        $order = Order::with([
            'items',
            'payments',
            'store',
            'employee',
            'invoices' => fn ($query) => $query->orderBy('issued_at')->orderBy('id'),
        ])
            ->where('order_number', $number)
            ->where('channel', 'tpv')
            ->where('store_id', $terminal->store_id)
            ->firstOrFail();

        return view('tpv.ticket', [
            'terminal' => $terminal,
            'order' => $order,
        ]);
    }
}