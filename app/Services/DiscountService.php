<?php

namespace App\Services;

use App\Models\Discount;
use App\Support\Price;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiscountService
{
    // Busca un código y comprueba que se puede usar ahora con este pedido.
    // $baseTotalCents es el total con IVA del carrito, antes del descuento.
    public function find(string $code, int $baseTotalCents): Discount
    {
        $discount = Discount::where('code', mb_strtoupper(trim($code)))->first();

        if ($discount === null || ! $discount->is_active) {
            $this->fail('Ese código de descuento no es válido.');
        }

        if ($discount->valid_from !== null && now()->lt($discount->valid_from)) {
            $this->fail('Ese código todavía no está activo.');
        }

        if ($discount->valid_until !== null && now()->gt($discount->valid_until)) {
            $this->fail('Ese código ha caducado.');
        }

        if ($discount->max_uses !== null && $discount->uses_count >= $discount->max_uses) {
            $this->fail('Ese código ya se ha agotado.');
        }

        if ($discount->min_order_amount !== null) {
            $minimum = Price::toUnits((string) $discount->min_order_amount, 2);

            if ($baseTotalCents < $minimum) {
                $this->fail('Este código requiere un pedido mínimo de ' . Price::format($minimum) . '.');
            }
        }

        return $discount;
    }

    // Reserva un uso del código. Es una sola sentencia, así dos pedidos simultáneos
    // no pueden gastar el último uso a la vez.
    public function reserveUse(Discount $discount): void
    {
        $updated = DB::table('discounts')
            ->where('id', $discount->id)
            ->where(fn ($query) => $query->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'))
            ->increment('uses_count');

        if ($updated === 0) {
            $this->fail('Ese código ya se ha agotado.');
        }
    }

    // Libera un uso (cuando el pedido se cancela o caduca sin pagar)
    public function releaseUse(int $discountId): void
    {
        DB::table('discounts')
            ->where('id', $discountId)
            ->where('uses_count', '>', 0)
            ->decrement('uses_count');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['discount_code' => $message]);
    }
}