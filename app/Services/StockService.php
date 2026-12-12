<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\FulfillmentStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Store;
use App\Models\User;
use App\Support\Price;
use App\Support\StoreAccess;
use App\Enums\StockReservationStatus;
use Illuminate\Database\Eloquent\Collection;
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

    public function reserveForOrderItem(
        int $storeId,
        int $productId,
        string $quantity,
        int $orderItemId,
    ): array {
        if (! preg_match('/^\d{1,7}(?:\.\d{1,3})?$/D', $quantity)) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad que se desea reservar no es válida.',
            ]);
        }

        $requiredUnits = Price::toUnits($quantity, 3);

        if ($requiredUnits <= 0) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad reservada debe ser positiva.',
            ]);
        }

        return DB::transaction(function () use (
            $storeId,
            $productId,
            $requiredUnits,
            $orderItemId,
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

            $stock = DB::table('product_stocks')
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            $error = 'No hay existencias disponibles suficientes de «'
                .$product->name.'» en esta tienda.';

            if (
                $stock === null
                || Price::toUnits((string) $stock->quantity, 3) < $requiredUnits
            ) {
                throw ValidationException::withMessages([
                    'lines' => $error,
                ]);
            }

            $orderItem = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('order_items.id', $orderItemId)
                ->where('order_items.product_id', $productId)
                ->where('orders.store_id', $storeId)
                ->where('orders.channel', 'online')
                ->select('order_items.quantity')
                ->first();

            if (
                $orderItem === null
                || Price::toUnits((string) $orderItem->quantity, 3) !== $requiredUnits
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'La línea de pedido no corresponde a la reserva de stock.',
                ]);
            }

            $alreadyReserved = StockReservation::query()
                ->where('order_item_id', $orderItemId)
                ->exists();

            if ($alreadyReserved) {
                throw ValidationException::withMessages([
                    'lines' => 'Esta línea de pedido ya tiene reservas de stock.',
                ]);
            }

            $alreadyConsumed = StockMovement::query()
                ->where('order_item_id', $orderItemId)
                ->where('movement_type', MovementType::Sale->value)
                ->exists();

            if ($alreadyConsumed) {
                throw ValidationException::withMessages([
                    'lines' => 'Las existencias de esta línea ya se han descontado.',
                ]);
            }

            $batches = $this->lockAvailableBatches(
                $storeId,
                $productId
            );

            $availableByBatch = [];

            foreach ($batches as $batch) {
                $availableByBatch[$batch->id] =
                    $this->availableUnitsForBatch($batch);
            }

            if (array_sum($availableByBatch) < $requiredUnits) {
                throw ValidationException::withMessages([
                    'lines' => $error,
                ]);
            }

            $remainingUnits = $requiredUnits;
            $reservations = [];

            foreach ($batches as $batch) {
                if ($remainingUnits === 0) {
                    break;
                }

                $batchUnits = $availableByBatch[$batch->id];

                if ($batchUnits <= 0) {
                    continue;
                }

                $reservedUnits = min(
                    $remainingUnits,
                    $batchUnits
                );

                $reservedQuantity = sprintf(
                    '%d.%03d',
                    intdiv($reservedUnits, 1000),
                    $reservedUnits % 1000
                );

                $reservations[] = StockReservation::create([
                    'order_item_id' => $orderItemId,
                    'store_id' => $storeId,
                    'product_id' => $productId,
                    'batch_id' => $batch->id,
                    'quantity' => $reservedQuantity,
                    'status' => StockReservationStatus::Active,
                ]);

                $remainingUnits -= $reservedUnits;
            }

            return $reservations;
        });
    }

    public function releaseForOrderItem(int $orderItemId): int
    {
        return DB::transaction(function () use ($orderItemId): int {
            $orderItem = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('order_items.id', $orderItemId)
                ->where('orders.channel', 'online')
                ->select(
                    'order_items.product_id',
                    'orders.store_id'
                )
                ->first();

            if ($orderItem === null) {
                throw ValidationException::withMessages([
                    'lines' => 'La línea de pedido online no es válida.',
                ]);
            }

            DB::table('product_stocks')
                ->where('store_id', $orderItem->store_id)
                ->where('product_id', $orderItem->product_id)
                ->lockForUpdate()
                ->first();

            $reservations = StockReservation::query()
                ->where('order_item_id', $orderItemId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($reservations->contains(
                fn (StockReservation $reservation): bool =>
                    $reservation->status === StockReservationStatus::Consumed
            )) {
                throw ValidationException::withMessages([
                    'lines' => 'No se pueden liberar reservas ya consumidas.',
                ]);
            }

            $releasedCount = 0;
            $releasedAt = now();

            foreach ($reservations as $reservation) {
                if ($reservation->status !== StockReservationStatus::Active) {
                    continue;
                }

                $reservation->forceFill([
                    'status' => StockReservationStatus::Released,
                    'released_at' => $releasedAt,
                ])->save();

                $releasedCount++;
            }

            return $releasedCount;
        });
    }

    public function resolveReservation(
        int $reservationId,
        User $by,
        string $resolutionType,
        string $reason,
    ): StockReservation {
        if (! in_array($resolutionType, ['recovered', 'waste'], true)) {
            throw ValidationException::withMessages([
                'resolution_type' => 'El tipo de resolución no es válido.',
            ]);
        }

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'Introduce un motivo de entre 1 y 255 caracteres.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $reservationId,
                $by,
                $resolutionType,
                $reason,
            ): StockReservation {
                $reference = StockReservation::query()
                    ->findOrFail($reservationId);

                $orderItem = DB::table('order_items')
                    ->where('id', $reference->order_item_id)
                    ->first();

                if ($orderItem === null) {
                    throw ValidationException::withMessages([
                        'lines' => 'La línea de pedido no es válida.',
                    ]);
                }

                // Lock the order before locking stock and reservations.
                $order = Order::query()
                    ->lockForUpdate()
                    ->findOrFail($orderItem->order_id);

                abort_unless(
                    ($by->isAdmin() || $by->isEmployee())
                    && $by->is_active
                    && StoreAccess::canManage($by, $order->store_id),
                    403,
                );

                if (
                    ! DB::table('orders')
                        ->where('id', $order->id)
                        ->where('channel', 'online')
                        ->exists()
                    || ! in_array($order->fulfillment_status, [
                        FulfillmentStatus::Cancelled,
                        FulfillmentStatus::NotPickedUp,
                    ], true)
                ) {
                    throw ValidationException::withMessages([
                        'status' => 'Este pedido no permite resolver sus reservas.',
                    ]);
                }

                $storeId = (int) $order->store_id;
                $productId = (int) $orderItem->product_id;

                $stock = DB::table('product_stocks')
                    ->where('store_id', $storeId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                $reservation = StockReservation::query()
                    ->lockForUpdate()
                    ->findOrFail($reservationId);

                if (
                    (int) $reservation->store_id !== $storeId
                    || (int) $reservation->product_id !== $productId
                    || (int) $reservation->order_item_id !== (int) $orderItem->id
                ) {
                    throw ValidationException::withMessages([
                        'lines' => 'La reserva no corresponde al pedido.',
                    ]);
                }

                if ($reservation->status !== StockReservationStatus::Active) {
                    throw ValidationException::withMessages([
                        'status' => 'Esta reserva ya no está activa.',
                    ]);
                }

                $batch = DB::table('product_batches')
                    ->where('id', $reservation->batch_id)
                    ->where('store_id', $storeId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if ($stock === null || $batch === null) {
                    throw ValidationException::withMessages([
                        'lines' => 'Las existencias o el lote reservado no están disponibles.',
                    ]);
                }

                $totalReservedUnits = Price::toUnits(
                    (string) StockReservation::query()
                        ->where('store_id', $storeId)
                        ->where('product_id', $productId)
                        ->where('status', StockReservationStatus::Active->value)
                        ->sum('quantity'),
                    3
                );

                if (
                    Price::toUnits((string) $stock->quantity, 3)
                        < $totalReservedUnits
                    || Price::toUnits((string) $batch->quantity_remaining, 3)
                        < $this->reservedUnitsForBatch((int) $batch->id)
                ) {
                    throw ValidationException::withMessages([
                        'lines' => 'Las existencias físicas no cubren las reservas activas.',
                    ]);
                }

                $today = now('Europe/Madrid')->toDateString();

                if (
                    $resolutionType === 'recovered'
                    && $batch->expires_at !== null
                    && $batch->expires_at < $today
                ) {
                    throw ValidationException::withMessages([
                        'resolution_type' => 'No se puede recuperar mercancía de un lote caducado.',
                    ]);
                }

                // Release the reservation before applying a possible waste movement.
                $reservation->forceFill([
                    'status' => StockReservationStatus::Released,
                    'released_at' => now(),
                    'resolution_type' => $resolutionType,
                    'resolved_by' => $by->id,
                    'resolution_reason' => $reason,
                ])->save();

                if ($resolutionType === 'waste') {
                    $this->apply(
                        storeId: $storeId,
                        productId: $productId,
                        type: MovementType::Waste,
                        quantity: '-'.(string) $reservation->quantity,
                        userId: $by->id,
                        batchId: (int) $reservation->batch_id,
                        orderItemId: (int) $reservation->order_item_id,
                        reason: $reason,
                        adjustBatch: true,
                    );
                }

                return $reservation;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'lines' => $e->getMessage(),
            ]);
        }
    }

    public function validateForOrderItem(int $orderItemId): void
    {
        DB::transaction(function () use ($orderItemId) {
            $this->lockAndValidateReservations($orderItemId);
        });
    }

    private function lockAndValidateReservations(
        int $orderItemId,
        bool $allowConsumed = false,
    ): array {
        $orderItem = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.id', $orderItemId)
            ->where('orders.channel', 'online')
            ->select(
                'order_items.product_id',
                'order_items.quantity',
                'orders.store_id'
            )
            ->first();

        if ($orderItem === null) {
            throw ValidationException::withMessages([
                'lines' => 'La línea de pedido online no es válida.',
            ]);
        }

        $storeId = (int) $orderItem->store_id;
        $productId = (int) $orderItem->product_id;

        $stock = DB::table('product_stocks')
            ->where('store_id', $storeId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        $reservations = StockReservation::query()
            ->where('order_item_id', $orderItemId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($reservations->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => 'Esta línea de pedido no tiene reservas de stock.',
            ]);
        }

        $reservedUnits = 0;

        foreach ($reservations as $reservation) {
            if (
                (int) $reservation->store_id !== $storeId
                || (int) $reservation->product_id !== $productId
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'Las reservas no corresponden a la línea de pedido.',
                ]);
            }

            $reservedUnits += Price::toUnits(
                (string) $reservation->quantity,
                3
            );
        }

        $requiredUnits = Price::toUnits(
            (string) $orderItem->quantity,
            3
        );

        if ($reservedUnits !== $requiredUnits) {
            throw ValidationException::withMessages([
                'lines' => 'La cantidad reservada no coincide con la cantidad del pedido.',
            ]);
        }

        if (
            $allowConsumed
            && $reservations->every(
                fn (StockReservation $reservation): bool =>
                    $reservation->status === StockReservationStatus::Consumed
            )
        ) {
            return [$storeId, $productId, $reservations, true];
        }

        if (! $reservations->every(
            fn (StockReservation $reservation): bool =>
                $reservation->status === StockReservationStatus::Active
        )) {
            throw ValidationException::withMessages([
                'lines' => 'Las reservas del pedido no están activas.',
            ]);
        }

        $alreadyConsumed = StockMovement::query()
            ->where('order_item_id', $orderItemId)
            ->where('movement_type', MovementType::Sale->value)
            ->exists();

        if ($alreadyConsumed) {
            throw ValidationException::withMessages([
                'lines' => 'Las existencias de esta línea ya se han descontado.',
            ]);
        }

        $totalReservedUnits = Price::toUnits(
            (string) StockReservation::query()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->where('status', StockReservationStatus::Active->value)
                ->sum('quantity'),
            3
        );

        if (
            $stock === null
            || Price::toUnits((string) $stock->quantity, 3) < $totalReservedUnits
        ) {
            throw ValidationException::withMessages([
                'lines' => 'No hay existencias físicas suficientes para cubrir las reservas.',
            ]);
        }

        $batches = DB::table('product_batches')
            ->where('store_id', $storeId)
            ->where('product_id', $productId)
            ->whereIn('id', $reservations->pluck('batch_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $today = now('Europe/Madrid')->toDateString();

        foreach ($reservations as $reservation) {
            $batch = $batches->get($reservation->batch_id);

            if ($batch === null) {
                throw ValidationException::withMessages([
                    'lines' => 'El lote reservado no está disponible.',
                ]);
            }

            if (
                $batch->expires_at !== null
                && $batch->expires_at < $today
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'No se puede utilizar mercancía de un lote reservado caducado.',
                ]);
            }

            if (
                Price::toUnits((string) $batch->quantity_remaining, 3)
                < $this->reservedUnitsForBatch((int) $batch->id)
            ) {
                throw ValidationException::withMessages([
                    'lines' => 'El lote no dispone de existencias suficientes para sus reservas.',
                ]);
            }
        }

        return [$storeId, $productId, $reservations, false];
    }

    public function consumeForOrderItem(
        int $orderItemId,
        int $userId,
    ): array {
        try {
            return DB::transaction(function () use (
                $orderItemId,
                $userId,
            ): array {
                [
                    $storeId,
                    $productId,
                    $reservations,
                    $alreadyConsumed,
                ] = $this->lockAndValidateReservations(
                    $orderItemId,
                    allowConsumed: true
                );

                if ($alreadyConsumed) {
                    return [];
                }

                $movements = [];
                $consumedAt = now();

                foreach ($reservations as $reservation) {
                    // Consume the reservation before applying its stock movement.
                    $reservation->forceFill([
                        'status' => StockReservationStatus::Consumed,
                        'consumed_at' => $consumedAt,
                    ])->save();

                    $movements[] = $this->apply(
                        storeId: $storeId,
                        productId: $productId,
                        type: MovementType::Sale,
                        quantity: '-'.(string) $reservation->quantity,
                        userId: $userId,
                        batchId: (int) $reservation->batch_id,
                        orderItemId: $orderItemId,
                        reason: 'Salida de mercancía por entrega de pedido online',
                        adjustBatch: true,
                    );
                }

                return $movements;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'lines' => $e->getMessage(),
            ]);
        }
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

            $batches = $this->lockAvailableBatches(
                $storeId,
                $productId
            );

            $availableByBatch = [];

            foreach ($batches as $batch) {
                $availableByBatch[$batch->id] =
                    $this->availableUnitsForBatch($batch);
            }

            $availableUnits = array_sum($availableByBatch);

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

                $batchUnits = $availableByBatch[$batch->id];

                if ($batchUnits <= 0) {
                    continue;
                }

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

    public function availableQuantity(int $storeId, int $productId): string
    {
        $quantity = $this->availabilityQuery()
            ->where('batches.store_id', $storeId)
            ->where('batches.product_id', $productId)
            ->first()
            ?->available_quantity;

        return (string) ($quantity ?? '0.000');
    }

    public function availabilityQuery(): \Illuminate\Database\Query\Builder
    {
        $today = now('Europe/Madrid')->toDateString();

        $reservations = DB::table('stock_reservations')
            ->where('status', StockReservationStatus::Active->value)
            ->select('batch_id')
            ->selectRaw('SUM(quantity) AS reserved_quantity')
            ->groupBy('batch_id');

        return DB::table('product_batches as batches')
            ->leftJoinSub(
                $reservations,
                'reservations',
                'reservations.batch_id',
                '=',
                'batches.id'
            )
            ->select('batches.store_id', 'batches.product_id')
            ->selectRaw(
                'SUM(COALESCE(reservations.reserved_quantity, 0))
                    AS reserved_quantity'
            )
            ->selectRaw(
                'SUM(
                    CASE
                        WHEN batches.expires_at < ?
                        THEN batches.quantity_remaining
                        ELSE 0
                    END
                ) AS expired_quantity',
                [$today]
            )
            ->selectRaw(
                'SUM(
                    CASE
                        WHEN batches.expires_at IS NULL
                            OR batches.expires_at >= ?
                        THEN GREATEST(
                            batches.quantity_remaining
                            - COALESCE(reservations.reserved_quantity, 0),
                            0
                        )
                        ELSE 0
                    END
                ) AS available_quantity',
                [$today]
            )
            ->groupBy('batches.store_id', 'batches.product_id');
    }

    private function reservedUnitsForBatch(int $batchId): int
    {
        $quantity = StockReservation::query()
            ->where('batch_id', $batchId)
            ->where('status', StockReservationStatus::Active->value)
            ->sum('quantity');

        return Price::toUnits((string) $quantity, 3);
    }

    private function availableUnitsForBatch(ProductBatch $batch): int
    {
        $physicalUnits = Price::toUnits(
            (string) $batch->quantity_remaining,
            3
        );

        return max(
            0,
            $physicalUnits - $this->reservedUnitsForBatch($batch->id)
        );
    }

    private function lockAvailableBatches(
        int $storeId,
        int $productId,
    ): Collection {
        $today = now('Europe/Madrid')->toDateString();

        return ProductBatch::query()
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

        if ((float) $quantity < 0) {
            $reservedQuantity = StockReservation::query()
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->where('status', StockReservationStatus::Active->value)
                ->sum('quantity');

            $stockQuantity = DB::table('product_stocks')
                ->where('store_id', $storeId)
                ->where('product_id', $productId)
                ->value('quantity');

            if (
                Price::toUnits((string) $stockQuantity, 3)
                < Price::toUnits((string) $reservedQuantity, 3)
            ) {
                throw new InsufficientStockException(
                    'El movimiento compromete existencias reservadas para pedidos online.'
                );
            }

            if ($adjustBatch && $batchId !== null) {
                $batch = ProductBatch::query()
                    ->where('store_id', $storeId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->findOrFail($batchId);

                $remainingUnits = Price::toUnits(
                    (string) $batch->quantity_remaining,
                    3
                ) - Price::toUnits(ltrim($quantity, '-'), 3);

                if ($remainingUnits < $this->reservedUnitsForBatch($batchId)) {
                    throw new InsufficientStockException(
                        'El movimiento compromete existencias reservadas de este lote.'
                    );
                }
            }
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
