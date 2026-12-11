<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\Store;
use App\Support\Price;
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

    public function consumeForSale(
        int $storeId,
        int $productId,
        string $quantity,
        int $userId,
        int $orderItemId,
    ): array {
        if (! preg_match('/^\d{1,7}(?:\.\d{1,3})?$/D', $quantity)) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad de venta no es válida.',
            ]);
        }

        $requiredUnits = Price::toUnits($quantity, 3);

        if ($requiredUnits <= 0) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad de venta debe ser positiva.',
            ]);
        }

        return DB::transaction(function () use (
            $storeId,
            $productId,
            $requiredUnits,
            $userId,
            $orderItemId
        ) {
            $product = Product::findOrFail($productId);

            if (
                $product->unit_type->value === 'unit'
                && $requiredUnits % 1000 !== 0
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'Los productos vendidos por unidades requieren cantidades enteras.',
                ]);
            }

            // Lock stock before locking batches.
            $stock = DB::table('product_stocks')
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $error = 'No hay existencias aptas suficientes de «'
                .$product->name.'» en esta tienda.';

            if (
                $stock === null
                || Price::toUnits((string) $stock->quantity, 3) < $requiredUnits
            ) {
                throw ValidationException::withMessages([
                    'lines' => $error,
                ]);
            }

            // Verify that the order item belongs to this store and product.
            $orderItem = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('order_items.id', $orderItemId)
                ->where('order_items.product_id', $productId)
                ->where('orders.store_id', $storeId)
                ->select('order_items.quantity')
                ->first();

            if (
                $orderItem === null
                || Price::toUnits((string) $orderItem->quantity, 3) !== $requiredUnits
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'La línea de pedido no corresponde al movimiento de stock.',
                ]);
            }

            // Prevent consuming the same order item twice.
            $alreadyConsumed = StockMovement::query()
                ->where('order_item_id', $orderItemId)
                ->where('movement_type', MovementType::Sale->value)
                ->exists();

            if ($alreadyConsumed) {
                throw ValidationException::withMessages([
                    'lines' => 'Las existencias de esta línea ya se han descontado.',
                ]);
            }

            $today = now('Europe/Madrid')->toDateString();

            // FEFO: earliest expiration first, undated batches last.
            $batches = ProductBatch::query()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->where('quantity_remaining', '>', 0)
                ->where(function ($query) use ($today) {
                    $query
                        ->whereNull('expires_at')
                        ->orWhere('expires_at', '>=', $today);
                })
                ->orderByRaw('expires_at ASC NULLS LAST')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $availableUnits = $batches->sum(
                fn (ProductBatch $batch): int => Price::toUnits(
                    (string) $batch->quantity_remaining,
                    3
                )
            );

            if ($availableUnits < $requiredUnits) {
                throw ValidationException::withMessages([
                    'lines' => $error,
                ]);
            }

            $remainingUnits = $requiredUnits;
            $movements = [];

            foreach ($batches as $batch) {
                if ($remainingUnits === 0) {
                    break;
                }

                $batchUnits = Price::toUnits(
                    (string) $batch->quantity_remaining,
                    3
                );

                $consumedUnits = min($remainingUnits, $batchUnits);

                $movementQuantity = sprintf(
                    '-%d.%03d',
                    intdiv($consumedUnits, 1000),
                    $consumedUnits % 1000
                );

                $movements[] = $this->apply(
                    storeId: $storeId,
                    productId: $productId,
                    type: MovementType::Sale,
                    quantity: $movementQuantity,
                    userId: $userId,
                    batchId: $batch->id,
                    orderItemId: $orderItemId,
                    reason: 'Salida de mercancía por venta',
                    adjustBatch: true,
                );

                $remainingUnits -= $consumedUnits;
            }

            return $movements;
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
