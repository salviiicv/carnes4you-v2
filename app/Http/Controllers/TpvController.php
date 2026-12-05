<?php

namespace App\Http\Controllers;

use App\Models\TpvSession;
use App\Models\TpvTerminal;
use App\Services\TpvAuthService;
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

    // Pantalla inicial del TPV
    public function home(Request $request): View
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        return view('tpv.home', [
            'terminal' => $terminal,
            'session' => TpvSession::where('tpv_terminal_id', $terminal->id)->whereNull('closed_at')->first(),
        ]);
    }

    // Comprobación de identificación (provisional: en los siguientes pasos se usa al abrir caja y al vender)
    public function identify(Request $request, TpvAuthService $auth): RedirectResponse
    {
        /** @var TpvTerminal $terminal */
        $terminal = $request->attributes->get('tpv_terminal');

        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:6'],
        ]);

        $employee = $auth->authenticate($terminal, $data['employee_code'], $data['pin']);

        return redirect()->route('tpv')->with('status', 'Identificación correcta: ' . trim($employee->name . ' ' . $employee->surname));
    }
}