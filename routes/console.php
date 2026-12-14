<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cada minuto se cancelan los pedidos online que no se han pagado a tiempo
Schedule::command('orders:expire-unpaid')->everyMinute();

// Cada 5 minutos se marcan como no recogidos los pedidos listos cuya reserva ha vencido
Schedule::command('orders:expire-ready')->everyFiveMinutes();

// Cada 5 minutos se recuperan las facturas pendientes de pedidos pagados
Schedule::command('invoices:recover-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Reconcilia los reembolsos de cobros sobrantes con Stripe.
Schedule::command('payments:reconcile-surplus')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);