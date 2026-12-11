<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    // Registra la entrada de un lote: crea el lote y su movimiento de compra
    public function receiveBatch(
        int $storeId,
        int $productId,
        int $supplierId,
        string $batchCode,
        string $quantity,
        int $userId,
        string $receivedAt,
        ?string $expiresAt = null,
        ?string $origin = null,
        ?string $costPrice = null,
    ): ProductBatch {
        return DB::transaction(function () use (
            $storeId, $productId, $supplierId, $batchCode, $quantity, $userId, $receivedAt, $expiresAt, $origin, $costPrice
        ) {
            $batch = ProductBatch::create([
                'store_id' => $storeId,
                'product_id' => $productId,
                'supplier_id' => $supplierId,
                'batch_code' => $batchCode,
                'origin' => $origin,
                'received_at' => $receivedAt,
                'expires_at' => $expiresAt,
                'quantity_received' => $quantity,
                'quantity_remaining' => $quantity,
                'cost_price' => $costPrice,
            ]);

            // El lote ya nace con su cantidad: el movimiento no vuelve a sumarla al lote
            $this->apply(
                $storeId, $productId, MovementType::Purchase, $quantity, $userId, $batch->id, null, 'Entrada del lote '.$batchCode, false
            );

            return $batch;
        });
    }

    // Registra un movimiento y actualiza el stock. La cantidad lleva signo: positivo entra, negativo sale.
    public function record(
        int $storeId,
        int $productId,
        MovementType $type,
        string $quantity,
        int $userId,
        ?int $batchId = null,
        ?int $orderItemId = null,
        ?string $reason = null,
    ): StockMovement {
        return DB::transaction(function () use (
            $storeId, $productId, $type, $quantity, $userId, $batchId, $orderItemId, $reason
        ) {
            return $this->apply(
                $storeId, $productId, $type, $quantity, $userId, $batchId, $orderItemId, $reason, true
            );
        });
    }

    public function recordManualMovement(
        int $storeId,
        int $productId,
        int $batchId,
        MovementType $type,
        string $quantity,
        int $userId,
        string $reason,
    ): StockMovement {
        if (! in_array($type, [
            MovementType::Waste,
            MovementType::Adjustment,
        ], true)) {
            throw ValidationException::withMessages([
                'movement_type' => 'El tipo de movimiento manual no es válido.',
            ]);
        }

        $store = Store::query()
            ->where('is_active', true)
            ->find($storeId);

        if (! $store) {
            throw ValidationException::withMessages([
                'store_id' => 'Selecciona una tienda activa.',
            ]);
        }

        $product = Product::query()
            ->where('is_active', true)
            ->find($productId);

        if (! $product) {
            throw ValidationException::withMessages([
                'product_id' => 'Selecciona un producto activo.',
            ]);
        }

        $batch = ProductBatch::query()
            ->where('store_id', $storeId)
            ->where('product_id', $productId)
            ->find($batchId);

        if (! $batch) {
            throw ValidationException::withMessages([
                'batch_id' => 'El lote no pertenece a la tienda y al producto seleccionados.',
            ]);
        }

        if (
            ! preg_match('/^-?\d{1,7}(?:\.\d{1,3})?$/D', $quantity)
            || (float) $quantity === 0.0
        ) {
            throw ValidationException::withMessages([
                'quantity' => 'Introduce una cantidad distinta de cero y con un máximo de tres decimales.',
            ]);
        }

        if (
            $product->unit_type->value === 'unit'
            && ! preg_match('/^-?\d+(?:\.0{1,3})?$/D', $quantity)
        ) {
            throw ValidationException::withMessages([
                'quantity' => 'Los productos vendidos por unidades requieren cantidades enteras.',
            ]);
        }

        if (
            $type === MovementType::Waste
            && (float) $quantity > 0
        ) {
            throw ValidationException::withMessages([
                'quantity' => 'Una merma debe reducir las existencias.',
            ]);
        }

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'Introduce un motivo de entre 1 y 255 caracteres.',
            ]);
        }

        try {
            return $this->record(
                storeId: $storeId,
                productId: $productId,
                type: $type,
                quantity: $quantity,
                userId: $userId,
                batchId: $batchId,
                orderItemId: null,
                reason: $reason,
            );
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'quantity' => $e->getMessage(),
            ]);
        }
    }
    
    public function setLowStockThreshold(
        int $storeId,
        int $productId,
        ?string $threshold,
    ): void {
        DB::transaction(function () use ($storeId, $productId, $threshold) {
            $product = Product::withTrashed()->findOrFail($productId);

            if ($threshold !== null) {
                if (! preg_match('/^\d{1,7}(?:\.\d{1,3})?$/D', $threshold)) {
                    throw ValidationException::withMessages([
                        'low_stock_threshold' => 'Introduce una cantidad válida con un máximo de tres decimales.',
                    ]);
                }

                if (
                    $product->unit_type->value === 'unit'
                    && ! preg_match('/^\d+(?:\.0{1,3})?$/D', $threshold)
                ) {
                    throw ValidationException::withMessages([
                        'low_stock_threshold' => 'Los productos vendidos por unidades requieren un umbral entero.',
                    ]);
                }
            }

            $stock = DB::table('product_stocks')
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                throw ValidationException::withMessages([
                    'low_stock_threshold' => 'El registro de existencias ya no está disponible.',
                ]);
            }

            DB::table('product_stocks')
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->update([
                    'low_stock_threshold' => $threshold,
                ]);
        });
    }

    // Debe ejecutarse siempre dentro de una transacción, si algo falla, el movimiento y los cambios de stock se deshacen juntos
    private function apply(
        int $storeId,
        int $productId,
        MovementType $type,
        string $quantity,
        int $userId,
        ?int $batchId,
        ?int $orderItemId,
        ?string $reason,
        bool $adjustBatch,
    ): StockMovement {
        // Garantiza que existe la fila de stock de esa tienda y producto
        DB::table('product_stocks')->insertOrIgnore([
            'store_id' => $storeId,
            'product_id' => $productId,
            'quantity' => '0',
            'updated_at' => now(),
        ]);

        // El propio UPDATE bloquea la fila, así que dos ventas simultáneas no pueden vender lo mismo. La condición impide que el stock quede negativo.
        $updated = DB::update(
            'UPDATE product_stocks SET quantity = quantity + ?, updated_at = ? WHERE store_id = ? AND product_id = ? AND quantity + ? >= 0',
            [$quantity, now(), $storeId, $productId, $quantity]
        );

        if ($updated === 0) {
            throw new InsufficientStockException;
        }

        // Si el movimiento es de un lote, también se actualiza lo que le queda
        if ($adjustBatch && $batchId !== null) {
            $batchUpdated = DB::update(
                'UPDATE product_batches SET quantity_remaining = quantity_remaining + ?, updated_at = ? WHERE id = ? AND quantity_remaining + ? >= 0 AND quantity_remaining + ? <= quantity_received',
                [$quantity, now(), $batchId, $quantity, $quantity]
            );

            if ($batchUpdated === 0) {
                throw new InsufficientStockException('El lote no admite ese movimiento.');
            }
        }

        return StockMovement::create([
            'store_id' => $storeId,
            'product_id' => $productId,
            'batch_id' => $batchId,
            'user_id' => $userId,
            'order_item_id' => $orderItemId,
            'movement_type' => $type,
            'quantity' => $quantity,
            'reason' => $reason,
        ]);
    }
}
