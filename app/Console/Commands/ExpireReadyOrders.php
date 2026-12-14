<?php

namespace App\Console\Commands;

use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ExpireReadyOrders extends Command
{
    protected $signature = 'orders:expire-ready';

    protected $description = 'Marca como no recogidos los pedidos listos cuya reserva ha vencido';

    public function handle(OrderStatusService $orders): int
    {
        $expired = Order::query()
            ->where('fulfillment_status', FulfillmentStatus::Ready->value)
            ->whereNull('cancellation_requested_at')
            ->where('expires_at', '<', now())
            ->get();

        $marked = 0;

        foreach ($expired as $order) {
            try {
                $orders->markNotPickedUp($order);
                $marked++;
            } catch (ValidationException) {
                // Lo cambió otra persona justo antes: no hay nada que hacer
            }
        }

        $this->info("Pedidos no recogidos: {$marked}");

        return self::SUCCESS;
    }
}