<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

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
                $storeId, $productId, MovementType::Purchase, $quantity, $userId, $batch->id, null, 'Entrada del lote ' . $batchCode, false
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
            throw new InsufficientStockException();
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