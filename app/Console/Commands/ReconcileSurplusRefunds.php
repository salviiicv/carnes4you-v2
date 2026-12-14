<?php

namespace App\Console\Commands;

use App\Enums\TransactionStatus;
use App\Models\OrderPayment;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileSurplusRefunds extends Command
{
    protected $signature = 'payments:reconcile-surplus
                            {--dry-run : Muestra los cobros pendientes sin reconciliarlos}';

    protected $description = 'Reconcilia los reembolsos de cobros sobrantes con Stripe';

    public function handle(PaymentService $payments): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $reconciled = 0;
        $pending = 0;
        $errors = 0;

        $query = OrderPayment::query()
            ->where('provider', 'stripe')
            ->where('payment_method', 'card_online')
            ->where('payment_type', 'payment')
            ->where('is_surplus', true)
            ->where('status', TransactionStatus::Captured->value);

        foreach ($query->lazyById(100) as $payment) {
            if ($dryRun) {
                $this->line("Cobro sobrante pendiente: {$payment->id}");
                $pending++;

                continue;
            }

            try {
                if ($payments->reconcileSurplusRefund($payment->id)) {
                    $reconciled++;
                } else {
                    $pending++;
                }
            } catch (Throwable $e) {
                $errors++;

                Log::error('No se pudo reconciliar el reembolso del cobro sobrante', [
                    'payment_id' => $payment->id,
                    'error' => $e->getMessage(),
                ]);

                $this->error("Error al reconciliar el cobro {$payment->id}.");
            }
        }

        $this->info("Reembolsos reconciliados: {$reconciled}");
        $this->line("Cobros pendientes de reconciliación: {$pending}");
        $this->line("Incidencias: {$errors}");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}