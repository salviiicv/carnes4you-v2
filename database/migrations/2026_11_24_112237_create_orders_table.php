<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();       // C4Y-2026-000123
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('tpv_session_id')->nullable()->index();      // su clave ajena es compuesta (abajo)
            $table->string('channel', 10);      // online o tpv
            $table->string('fulfillment_type', 10)->default('pickup');      // pickup o delivery
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('fulfillment_status', 20)->default('pending_payment');
            $table->foreignId('delivery_zone_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('shipping_address_id')->nullable()->index()->constrained('addresses')->restrictOnDelete();
            $table->foreignId('billing_address_id')->nullable()->index()->constrained('addresses')->restrictOnDelete();
            $table->jsonb('shipping_address')->nullable();       // copia en el momento de comprar
            $table->jsonb('billing_address')->nullable();
            $table->string('customer_name')->nullable();        // copia; nulo en venta de mostrador sin cliente
            $table->string('customer_phone', 30)->nullable();
            $table->string('customer_email')->nullable();
            $table->foreignId('discount_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('discount_code', 50)->nullable();        // copia
            $table->decimal('discount_amount', 10, 2)->default(0);      // copia del importe aplicado
            $table->decimal('subtotal_net', 10, 2);         // suma de netos de línea
            $table->decimal('shipping_net', 10, 2)->default(0);
            $table->decimal('shipping_vat', 10, 2)->default(0);
            $table->decimal('tax_amount', 10, 2);       // IVA total, incluido el del envio
            $table->decimal('total_gross', 10, 2);      // total con IVA, definitivo
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('placed_at')->index();
            $table->timestamp('payment_expires_at')->nullable()->index();       // limite para pagar online
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();        // fin de la reserva de recogida
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('payment_status');
            $table->index('fulfillment_status');
        });

        // Número correlativo de pedido (se usa desde Order::nextOrderNumber)
        DB::statement('CREATE SEQUENCE IF NOT EXISTS order_number_seq START 1');

        // Una venta no puede registrarse en la caja de otra tienda (con tpv_session_id nulo no se comprueba)
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_tpv_session_store_fk FOREIGN KEY (tpv_session_id, store_id) REFERENCES tpv_sessions (id, store_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_channel_check CHECK (channel IN ('online', 'tpv'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_type_check CHECK (fulfillment_type IN ('pickup','delivery'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('unpaid', 'paid', 'refunded'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfillment_status_check CHECK (fulfillment_status IN ('pending_payment', 'received', 'preparing', 'ready', 'completed', 'cancelled', 'not_picked_up'))");

        // Online: cliente obligatorio y sin caja. TPV: caja y empleado obligatorios
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_online_check CHECK (channel <> 'online' OR (user_id IS NOT NULL AND tpv_session_id IS NULL))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_tpv_check CHECK (channel <> 'tpv' OR (tpv_session_id IS NOT NULL AND employee_id IS NOT NULL))");

        // El reparto exige zona
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_delivery_zone_check CHECK (fulfillment_type <> 'delivery' OR delivery_zone_id IS NOT NULL)");

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (discount_amount >= 0 AND subtotal_net >= 0 AND shipping_net >= 0 AND shipping_vat >= 0 AND tax_amount >= 0 AND total_gross >= 0)');

        // El total siempre cuadra con sus partes
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total_gross = subtotal_net + shipping_net + tax_amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        DB::statement('DROP SEQUENCE IF EXISTS order_number_seq');
    }
};