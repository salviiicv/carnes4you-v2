<?php

namespace App\Console\Commands;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Services\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BackfillStockReservations extends Command
{
    protected $signature = 'stock:backfill-reservations
                            {--dry-run : Simula la regularización sin guardar cambios}';

    protected $description = 'Regulariza las reservas de stock de pedidos online pendientes';

    public function handle(StockService $stock): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $processed = 0;
        $skipped = 0;
        $failed = 0;

        if ($dryRun) {
            $this->warn('Modo simulación: no se guardarán los cambios.');
            DB::beginTransaction();
        }

        try {
            $orders = Order::query()
                ->where('channel', 'online')
                ->where(function ($query) {
                    $query->where(function ($query) {
                        $query
                            ->where('payment_status', OrderPaymentStatus::Unpaid->value)
                            ->where('fulfillment_status', FulfillmentStatus::PendingPayment->value)
                            ->where('payment_expires_at', '>', now());
                    })->orWhere(function ($query) {
                        $query
                            ->where('payment_status', OrderPaymentStatus::Paid->value)
                            ->whereIn('fulfillment_status', [
                                FulfillmentStatus::Received->value,
                                FulfillmentStatus::Preparing->value,
                                FulfillmentStatus::Ready->value,
                            ]);
                    });
                })
                ->orderBy('placed_at')
                ->orderBy('id')
                ->get();

            foreach ($orders as $order) {
                try {
                    $created = DB::transaction(function () use ($order, $stock) {
                        $locked = Order::whereKey($order->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $eligible = (
                            $locked->payment_status === OrderPaymentStatus::Unpaid
                            && $locked->fulfillment_status === FulfillmentStatus::PendingPayment
                            && $locked->payment_expires_at !== null
                            && $locked->payment_expires_at->isFuture()
                        ) || (
                            $locked->payment_status === OrderPaymentStatus::Paid
                            && in_array($locked->fulfillment_status, [
                                FulfillmentStatus::Received,
                                FulfillmentStatus::Preparing,
                                FulfillmentStatus::Ready,
                            ], true)
                        );

                        if (! $eligible) {
                            return 0;
                        }

                        $items = $locked->items()
                            ->orderBy('product_id')
                            ->orderBy('id')
                            ->get();

                        $created = 0;

                        foreach ($items as $item) {
                            $reservations = DB::table('stock_reservations')
                                ->where('order_item_id', $item->id)
                                ->get();

                            if ($reservations->isNotEmpty()) {
                                $active = $reservations->every(
                                    fn ($reservation) =>
                                        $reservation->status === 'active'
                                        && (int) $reservation->store_id === (int) $locked->store_id
                                        && (int) $reservation->product_id === (int) $item->product_id
                                );

                                $reservedUnits = $reservations->sum(
                                    fn ($reservation) => \App\Support\Price::toUnits(
                                        (string) $reservation->quantity,
                                        3,
                                    )
                                );

                                if (! $active || $reservedUnits !== \App\Support\Price::toUnits((string) $item->quantity, 3)) {
                                    throw ValidationException::withMessages([
                                        'lines' => 'La línea tiene reservas incompatibles con el pedido.',
                                    ]);
                                }

                                continue;
                            }

                            $reservations = $stock->reserveForOrderItem(
                                storeId: $locked->store_id,
                                productId: $item->product_id,
                                quantity: (string) $item->quantity,
                                orderItemId: $item->id,
                            );

                            $created += count($reservations);
                        }

                        return $created;
                    });

                    if ($created === 0) {
                        $skipped++;

                        $this->line("{$order->order_number}: sin cambios.");

                        continue;
                    }

                    $processed++;

                    $this->info("{$order->order_number}: {$created} reservas generadas.");
                } catch (ValidationException $e) {
                    $failed++;

                    $this->error("{$order->order_number}: {$e->getMessage()}");
                }
            }

            $this->newLine();
            $this->info("Pedidos regularizados: {$processed}");
            $this->line("Pedidos sin cambios: {$skipped}");
            $this->line("Pedidos con incidencias: {$failed}");
        } finally {
            if ($dryRun) {
                DB::rollBack();

                $this->warn('Simulación finalizada. No se han guardado reservas.');
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}