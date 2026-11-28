<?php

namespace App\Console\Commands;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Cancela los pedidos online que no se han pagado dentro del plazo';

    public function handle(OrderService $orders): int
    {
        $expired = Order::query()
            ->where('channel', 'online')
            ->where('fulfillment_status', FulfillmentStatus::PendingPayment->value)
            ->where('payment_status', OrderPaymentStatus::Unpaid->value)
            ->where('payment_expires_at', '<', now())
            ->get();

        $cancelled = 0;

        foreach ($expired as $order) {
            if ($orders->cancelUnpaid($order, null, 'Caducado: no se pagó a tiempo')) {
                $cancelled++;
            }
        }

        $this->info("Pedidos caducados: {$cancelled}");

        return self::SUCCESS;
    }
}