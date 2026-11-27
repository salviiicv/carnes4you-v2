<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ShoppingCart;
use App\Models\ShoppingCartItem;
use App\Models\User;
use App\Support\Price;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    // El carrito activo del usuario; si no tiene, se crea.
    // La base de datos impide dos carritos activos a la vez.
    public function activeFor(User $user): ShoppingCart
    {
        $find = fn () => ShoppingCart::where('user_id', $user->id)->where('status', 'active');

        $cart = $find()->first();

        if ($cart !== null) {
            return $cart;
        }

        try {
            // user_id y status no son "fillable" a propósito: se asignan aquí, de forma explícita
            return ShoppingCart::forceCreate(['user_id' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            // Otra petición lo creó justo antes
            return $find()->firstOrFail();
        }
    }

    // Número de líneas del carrito (para el menú)
    public function lineCount(User $user): int
    {
        return ShoppingCartItem::whereHas('cart', fn ($query) => $query
            ->where('user_id', $user->id)
            ->where('status', 'active'))
            ->count();
    }

    // Añade un producto. Si ya hay una línea igual (mismo producto y misma preparación),
    // se suma la cantidad. $quantity ya viene validada ("0.500").
    public function add(User $user, Product $product, string $quantity, ?int $preparationId, ?string $notes): ShoppingCartItem
    {
        return DB::transaction(function () use ($user, $product, $quantity, $preparationId, $notes) {
            $cart = $this->activeFor($user);

            $item = $cart->items()
                ->where('product_id', $product->id)
                ->where('preparation_type_id', $preparationId)
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                return $cart->items()->create([
                    'product_id' => $product->id,
                    'preparation_type_id' => $preparationId,
                    'quantity' => $quantity,
                    'notes' => $notes,
                ]);
            }

            $total = Price::addQuantities((string) $item->quantity, $quantity);

            if (! Price::isValidQuantity($product, $total)) {
                throw ValidationException::withMessages([
                    'quantity' => 'La cantidad total en el carrito no es válida para este producto. Cambia la cantidad desde el carrito.',
                ]);
            }

            $item->update([
                'quantity' => $total,
                'notes' => $notes ?? $item->notes,
            ]);

            return $item;
        });
    }

    // El carrito con los importes calculados con los precios actuales.
    // Las líneas de productos que ya no están disponibles no suman al total.
    // @return array{lines: array<int, array<string, mixed>>, net: int, vat: int, total: int, has_unavailable: bool}
    public function summary(ShoppingCart $cart): array
    {
        $items = $cart->items()
            ->with([
                'product' => fn ($query) => $query->withTrashed()->with(['category', 'preparationTypes']),
                'preparationType',
            ])
            ->orderBy('id')
            ->get();

        $lines = [];
        $net = 0;
        $vat = 0;
        $hasUnavailable = false;

        foreach ($items as $item) {
            $product = $item->product;
            $preparation = $item->preparationType;

            $available = $product !== null
                && ! $product->trashed()
                && $product->is_active
                && $product->category->is_active
                && ($preparation === null
                    || ($preparation->is_active && $product->preparationTypes->contains('id', $preparation->id)));

            $totals = null;

            if ($available) {
                $totals = Price::line(
                    (string) $item->quantity,
                    (string) $product->price_net,
                    (string) ($preparation?->extra_price_net ?? '0'),
                    0,
                    (string) $product->vat_rate,
                );

                $net += $totals['net'];
                $vat += $totals['vat'];
            } else {
                $hasUnavailable = true;
            }

            $lines[] = [
                'item' => $item,
                'product' => $product,
                'preparation' => $preparation,
                'available' => $available,
                'totals' => $totals,
            ];
        }

        return [
            'lines' => $lines,
            'net' => $net,
            'vat' => $vat,
            'total' => $net + $vat,
            'has_unavailable' => $hasUnavailable,
        ];
    }
}