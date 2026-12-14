<?php

namespace App\Console\Commands;

use App\Enums\FulfillmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Services\InvoiceService;
use Illuminate\Console\Command;
use Throwable;

class RecoverPendingInvoices extends Command
{
    protected $signature = 'invoices:recover-pending
                            {--dry-run : Muestra los pedidos pendientes sin emitir facturas}';

    protected $description = 'Recupera las facturas originales y rectificativas pendientes';

    public function handle(InvoiceService $invoices): int
    {
        $dryRun = $this->option('dry-run');
        $pending = 0;
        $recovered = 0;
        $failed = 0;

        $orders = Order::query()
            ->where('invoice_required', true)
            ->where(function ($query) {
                $query->where(function ($query) {
                    $query->where('payment_status', OrderPaymentStatus::Paid->value)
                        ->whereDoesntHave('invoices');
                })->orWhere(function ($query) {
                    $query->where('payment_status', OrderPaymentStatus::Refunded->value)
                        ->whereHas('invoices', function ($query) {
                            $query->where('status', InvoiceStatus::Issued->value)
                                ->whereIn('invoice_type', [
                                    InvoiceType::Simplified->value,
                                    InvoiceType::Full->value
                                ])
                                ->whereDoesntHave('rectifications');
                        });
                });
            })
            ->lazyById(100);

        foreach ($orders as $order) {
            $pending++;

            if ($dryRun) {
                $this->line("Pendiente: {$order->order_number}");

                continue;
            }

            try {
                if ($order->payment_status === OrderPaymentStatus::Refunded) {
                    $invoice = $invoices->rectifyForOrder(
                        $order->id,
                        $this->rectificationReason($order),
                    );
                } else {
                    $invoice = $invoices->issueForOrder(
                        $order->id,
                        $order->invoice_customer,
                    );
                }

                $recovered++;

                $this->info(
                    "{$order->order_number}: {$invoice->series}-{$invoice->number}"
                );
            } catch (Throwable $e) {
                $failed++;

                $this->error(
                    "{$order->order_number}: {$e->getMessage()}"
                );

                report($e);
            }
        }

        $this->newLine();
        $this->line("Pedidos pendientes detectados: {$pending}");
        $this->line("Facturas recuperadas: {$recovered}");
        $this->line("Incidencias: {$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function rectificationReason(Order $order): string
    {
        $prefix = 'Cancelado por la tienda: ';

        $note = $order->statusHistories()
            ->where('status_type', 'fulfillment')
            ->where('to_status', FulfillmentStatus::Cancelled->value)
            ->latest('id')
            ->value('note');

        if (! is_string($note) || ! str_starts_with($note, $prefix)) {
            throw new \RuntimeException(
                'No se ha encontrado el motivo original de cancelación.'
            );
        }

        $reason = trim(mb_substr($note, mb_strlen($prefix)));

        if ($reason === '') {
            throw new \RuntimeException(
                'El motivo de cancelación está vacío.'
            );
        }

        return $reason;
    }
}