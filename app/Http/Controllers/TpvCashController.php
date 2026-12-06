<?php

namespace App\Http\Controllers;

use App\Enums\CashMovementType;
use App\Models\TpvSession;
use App\Models\TpvTerminal;
use App\Services\CashRegisterService;
use App\Services\TpvAuthService;
use App\Support\Price;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TpvCashController extends Controller
{
    public function __construct(
        private TpvAuthService $auth,
        private CashRegisterService $cash,
    ) {
    }

    public function open(Request $request): RedirectResponse
    {
        $terminal = $this->terminal($request);

        return $this->inBag('open', function () use ($request, $terminal) {
            $data = $request->validate([
                'employee_code' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
                'starting_cash' => ['required', 'string', 'max:20'],
                'notes' => ['nullable', 'string', 'max:255'],
            ]);

            $employee = $this->auth->authenticate($terminal, $data['employee_code'], $data['pin']);
            $cents = $this->money($data['starting_cash'], 'starting_cash');

            $this->cash->open($terminal, $employee, $cents, $data['notes'] ?? null);

            return redirect()->route('tpv')->with('status', 'Caja abierta por ' . $this->name($employee) . '.');
        });
    }

    public function movement(Request $request): RedirectResponse
    {
        $terminal = $this->terminal($request);

        return $this->inBag('movement', function () use ($request, $terminal) {
            $data = $request->validate([
                'employee_code' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
                'movement_type' => ['required', 'in:in,out'],
                'amount' => ['required', 'string', 'max:20'],
                'reason' => ['required', 'string', 'max:255'],
            ]);

            $employee = $this->auth->authenticate($terminal, $data['employee_code'], $data['pin']);
            $cents = $this->money($data['amount'], 'amount', allowZero: false);

            $session = $this->cash->currentSession($terminal)
                ?? throw ValidationException::withMessages(['caja' => 'No hay ninguna caja abierta.']);

            $this->cash->addMovement($session, $employee, CashMovementType::from($data['movement_type']), $cents, $data['reason']);

            return redirect()->route('tpv')->with('status', 'Movimiento de efectivo registrado.');
        });
    }

    public function close(Request $request): RedirectResponse
    {
        $terminal = $this->terminal($request);

        return $this->inBag('close', function () use ($request, $terminal) {
            $data = $request->validate([
                'employee_code' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
                'counted_cash' => ['required', 'string', 'max:20'],
                'notes' => ['nullable', 'string', 'max:255'],
            ]);

            $employee = $this->auth->authenticate($terminal, $data['employee_code'], $data['pin']);
            $cents = $this->money($data['counted_cash'], 'counted_cash');

            $session = $this->cash->currentSession($terminal)
                ?? throw ValidationException::withMessages(['caja' => 'No hay ninguna caja abierta.']);

            $closed = $this->cash->close($session, $employee, $cents, $data['notes'] ?? null);

            return redirect()->route('tpv.cash.summary', $closed->id)->with('status', 'Caja cerrada.');
        });
    }

    // Resumen del cierre (imprimible). Solo de sesiones de este terminal.
    public function summary(Request $request, int $session): View
    {
        $terminal = $this->terminal($request);

        $closed = TpvSession::with(['openedBy', 'closedBy'])
            ->where('tpv_terminal_id', $terminal->id)
            ->whereNotNull('closed_at')
            ->findOrFail($session);

        return view('tpv.summary', [
            'terminal' => $terminal,
            'session' => $closed,
            'summary' => $closed->closing_summary,
        ]);
    }

    private function terminal(Request $request): TpvTerminal
    {
        return $request->attributes->get('tpv_terminal');
    }

    // Lee un importe escrito en el formulario, en céntimos
    private function money(string $input, string $field, bool $allowZero = true): int
    {
        $cents = Price::parseMoney($input);

        if ($cents === null || (! $allowZero && $cents === 0)) {
            throw ValidationException::withMessages([
                $field => 'Escribe un importe válido, por ejemplo 150 o 12,50.',
            ]);
        }

        return $cents;
    }

    // Los errores de cada formulario van a su propia "bolsa", para que no salgan en los demás
    private function inBag(string $bag, Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            throw $e->errorBag($bag);
        }
    }

    private function name($employee): string
    {
        return trim($employee->name . ' ' . $employee->surname);
    }
}