<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('tpv_session_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('payment_method', 20);       // cash, card_pos, card_online
            $table->string('payment_type', 10);         // payment o refund
            $table->string('status', 20)->index();      // pending, captured, failed, refunded
            $table->decimal('amount', 10, 2);       // siempre positivo; el tipo indica el sentido
            $table->decimal('amount_tendered', 10, 2)->nullable();      // efectivo entregado
            $table->decimal('change_given', 10, 2)->nullable();         // cambio devuelto
            $table->string('provider', 30)->nullable();         // proveedor tipo stripe
            $table->string('provider_reference')->nullable();       // identificador del pago en el proveedor
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_method_check CHECK (payment_method IN ('cash','card_pos','card_online'))");
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_type_check CHECK (payment_type IN ('payment','refund'))");
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_status_check CHECK (status IN ('pending','captured','failed','refunded'))");
        DB::statement('ALTER TABLE order_payments ADD CONSTRAINT order_payments_amount_check CHECK (amount > 0)');

        // Pago online: sin caja. Efectivo y tarjeta del TPV: con caja
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_session_check CHECK ((payment_method = 'card_online') = (tpv_session_id IS NULL))");

        // Efectivo entregado y cambio: solo en efectivo, siempre juntos y coherentes
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_cash_check CHECK ((amount_tendered IS NULL AND change_given IS NULL) OR (payment_method = 'cash' AND amount_tendered IS NOT NULL AND change_given IS NOT NULL AND amount_tendered >= amount AND change_given = amount_tendered - amount))");

        // Un pago cobrado o reembolsado tiene fecha de pago
        DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_paid_at_check CHECK (status NOT IN ('captured','refunded') OR paid_at IS NOT NULL)");

        // Una misma referencia del proveedor no puede registrarse dos veces
        DB::statement('CREATE UNIQUE INDEX order_payments_provider_reference_unique ON order_payments (provider, provider_reference) WHERE provider_reference IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
    }
};