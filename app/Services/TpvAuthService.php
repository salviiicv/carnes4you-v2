<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\TpvTerminal;
use App\Models\User;
use App\Support\StoreAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// Comprueba el código de empleado y el PIN en el TPV
class TpvAuthService
{
    // Fallos seguidos antes de bloquear el PIN, y minutos de bloqueo
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 5;

    // Mismo mensaje para un código inexistente que para un PIN erróneo
    private const GENERIC_ERROR = 'El código de empleado o el PIN no son correctos.';

    private ?string $dummyHash = null;

    // Devuelve el empleado si todo es correcto; si no, lanza un error de validación
    public function authenticate(TpvTerminal $terminal, string $code, string $pin): User
    {
        $employee = User::query()
            ->where('employee_code', mb_strtoupper(trim($code)))
            ->where('role', UserRole::Employee->value)
            ->where('is_active', true)
            ->first();

        // Si el código no existe también se comprueba un PIN falso, para que tarde lo mismo
        // y no se pueda averiguar qué códigos existen midiendo el tiempo de respuesta
        if ($employee === null || $employee->pin_hash === null) {
            Hash::check($pin, $this->dummyHash());
            $this->fail(self::GENERIC_ERROR);
        }

        if ($employee->pin_locked_until !== null && $employee->pin_locked_until->isFuture()) {
            $this->fail(
                'PIN bloqueado hasta las ' . $employee->pin_locked_until->timezone('Europe/Madrid')->format('H:i')
                . '. Un administrador puede desbloquearlo antes.'
            );
        }

        if (! Hash::check($pin, $employee->pin_hash)) {
            $this->registerFailure($employee);
            $this->fail(self::GENERIC_ERROR);
        }

        // PIN correcto: solo puede trabajar en las tiendas donde está asignado
        if (! StoreAccess::canManage($employee, $terminal->store_id)) {
            $this->fail('Tu usuario no trabaja en esta tienda.');
        }

        if ($employee->pin_failed_attempts > 0 || $employee->pin_locked_until !== null) {
            DB::table('users')->where('id', $employee->id)->update([
                'pin_failed_attempts' => 0,
                'pin_locked_until' => null,
            ]);
        }

        return $employee;
    }

    // Suma un fallo y, al llegar al máximo, bloquea el PIN un rato
    private function registerFailure(User $employee): void
    {
        DB::transaction(function () use ($employee) {
            $row = User::whereKey($employee->id)->lockForUpdate()->first();
            $attempts = $row->pin_failed_attempts + 1;

            if ($attempts >= self::MAX_ATTEMPTS) {
                DB::table('users')->where('id', $row->id)->update([
                    'pin_failed_attempts' => 0,
                    'pin_locked_until' => now()->addMinutes(self::LOCK_MINUTES),
                ]);

                return;
            }

            DB::table('users')->where('id', $row->id)->update(['pin_failed_attempts' => $attempts]);
        });
    }

    private function dummyHash(): string
    {
        return $this->dummyHash ??= Hash::make('pin-falso-para-igualar-tiempos');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pin' => $message]);
    }
}