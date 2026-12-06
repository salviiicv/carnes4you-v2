<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Models\CashMovement;
use App\Models\TpvSession;
use App\Models\TpvTerminal;
use App\Models\User;
use App\Support\Price;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// La jornada de caja de un terminal: abrir, mover efectivo y cerrar con arqueo.
// Todos los importes viajan en céntimos.
class CashRegisterService
{
    // La caja abierta de un terminal, si la hay
    public function currentSession(TpvTerminal $terminal): ?TpvSession
    {
        return TpvSession::where('tpv_terminal_id', $terminal->id)->whereNull('closed_at')->first();
    }

    // Abre la caja con un fondo inicial. Solo puede haber una abierta por terminal.
    public function open(TpvTerminal $terminal, User $employee, int $startingCents, ?string $notes): TpvSession
    {
        try {
            return $terminal->sessions()->create([
                'store_id' => $terminal->store_id,
                'opened_by' => $employee->id,
                'opened_at' => now(),
                'starting_cash' => Price::centsToDecimal($startingCents),
                'notes' => $this->cleanNote($notes),
            ]);
        } catch (UniqueConstraintViolationException) {
            // El índice único parcial de la base de datos impide dos cajas abiertas
            throw ValidationException::withMessages(['caja' => 'Ya hay una caja abierta en este terminal.']);
        }
    }

    // Entrada o salida de efectivo, a nombre del empleado que se ha identificado
    public function addMovement(TpvSession $session, User $employee, CashMovementType $type, int $cents, string $reason): CashMovement
    {
        return DB::transaction(function () use ($session, $employee, $type, $cents, $reason) {
            // Se bloquea la sesión: así no se puede mover efectivo mientras se cierra la caja
            $locked = TpvSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->closed_at !== null) {
                throw ValidationException::withMessages(['caja' => 'La caja ya está cerrada.']);
            }

            // No se puede sacar más efectivo del que hay
            if ($type === CashMovementType::Out && $cents > $this->totals($locked)['expected']) {
                throw ValidationException::withMessages(['amount' => 'No hay tanto efectivo en la caja.']);
            }

            return $locked->cashMovements()->create([
                'user_id' => $employee->id,
                'movement_type' => $type,
                'amount' => Price::centsToDecimal($cents),
                'reason' => trim($reason),
            ]);
        });
    }

    // Los importes de la jornada hasta ahora, en céntimos.
    // expected = fondo + cobros en efectivo − devoluciones en efectivo + entradas − salidas
    // @return array{starting: int, cash_sales: int, cash_refunds: int, card_sales: int, card_refunds: int, cash_in: int, cash_out: int, expected: int, sales_count: int}
    public function totals(TpvSession $session): array
    {
        $payments = fn (string $method, string $type): int => $this->sum(
            DB::table('order_payments')
                ->where('tpv_session_id', $session->id)
                ->where('payment_method', $method)
                ->where('payment_type', $type)
                ->where('status', 'captured')
        );

        $movements = fn (string $type): int => $this->sum(
            DB::table('cash_movements')
                ->where('tpv_session_id', $session->id)
                ->where('movement_type', $type)
        );

        $starting = Price::toUnits((string) $session->starting_cash, 2);
        $cashSales = $payments('cash', 'payment');
        $cashRefunds = $payments('cash', 'refund');
        $cashIn = $movements('in');
        $cashOut = $movements('out');

        return [
            'starting' => $starting,
            'cash_sales' => $cashSales,
            'cash_refunds' => $cashRefunds,
            'card_sales' => $payments('card_pos', 'payment'),
            'card_refunds' => $payments('card_pos', 'refund'),
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected' => $starting + $cashSales - $cashRefunds + $cashIn - $cashOut,
            'sales_count' => DB::table('orders')->where('tpv_session_id', $session->id)->count(),
        ];
    }

    // Cierra la caja: compara el efectivo contado con el esperado y guarda el resumen.
    // Una vez cerrada, la sesión no se puede modificar (lo impide la base de datos).
    public function close(TpvSession $session, User $employee, int $countedCents, ?string $notes): TpvSession
    {
        return DB::transaction(function () use ($session, $employee, $countedCents, $notes) {
            $locked = TpvSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->closed_at !== null) {
                throw ValidationException::withMessages(['caja' => 'Esta caja ya está cerrada.']);
            }

            $totals = $this->totals($locked);
            $difference = $countedCents - $totals['expected'];

            // El cierre siempre es posterior a la apertura (lo exige la base de datos)
            $closedAt = now();
            if ($closedAt->lte($locked->opened_at)) {
                $closedAt = $locked->opened_at->copy()->addSecond();
            }

            $decimal = fn (int $cents): string => Price::centsToDecimal($cents);

            $locked->forceFill([
                'closed_by' => $employee->id,
                'closed_at' => $closedAt,
                'closing_cash' => $decimal($countedCents),
                'expected_cash' => $decimal($totals['expected']),
                'difference' => $decimal($difference),
                'closing_summary' => [
                    'starting_cash' => $decimal($totals['starting']),
                    'cash_sales' => $decimal($totals['cash_sales']),
                    'cash_refunds' => $decimal($totals['cash_refunds']),
                    'card_sales' => $decimal($totals['card_sales']),
                    'card_refunds' => $decimal($totals['card_refunds']),
                    'cash_in' => $decimal($totals['cash_in']),
                    'cash_out' => $decimal($totals['cash_out']),
                    'sales_count' => $totals['sales_count'],
                    'total_sales' => $decimal($totals['cash_sales'] + $totals['card_sales']),
                ],
                'notes' => $this->cleanNote($notes) ?? $locked->notes,
            ])->save();

            return $locked;
        });
    }

    // Suma de importes de una consulta, en céntimos (0 si no hay filas)
    private function sum(Builder $query): int
    {
        $total = $query->selectRaw('COALESCE(SUM(amount), 0) AS total')->value('total');

        return Price::toUnits((string) $total, 2);
    }

    private function cleanNote(?string $note): ?string
    {
        return $note !== null && trim($note) !== '' ? trim($note) : null;
    }
}