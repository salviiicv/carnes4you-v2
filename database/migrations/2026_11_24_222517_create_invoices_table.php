<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Necesario para la clave ajena compuesta de las facturas
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_id_store_unique UNIQUE (id, store_id)');

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();      // la serie y el emisor dependen de la tienda
            $table->unsignedBigInteger('order_id')->index();        // su clave ajena es compuesta
            $table->string('series', 10);       // por ejemplo A, o R para rectificativas
            $table->integer('number');      // correlativo dentro de la serie
            $table->string('invoice_type', 20);     // simplified, full, rectifying
            $table->unsignedBigInteger('rectifies_invoice_id')->nullable()->index();        // solo en rectificativas
            $table->string('status', 10)->default('issued');        // issued o voided
            $table->timestamp('issued_at');
            $table->jsonb('issuer');        // copia de los datos de la tienda
            $table->jsonb('customer')->nullable();          // copia de los datos del cliente (nulo en simplificadas sin cliente)
            $table->decimal('subtotal_net', 10, 2);
            $table->decimal('tax_amount', 10, 2);
            $table->decimal('total_gross', 10, 2);
            $table->timestamps();

            $table->unique(['store_id', 'series', 'number']);

            // Necesario para la clave ajena compuesta de las rectificaciones
            $table->unique(['id', 'store_id', 'order_id']);
        });

        // La factura es de la misma tienda que su pedido
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_order_store_fk FOREIGN KEY (order_id, store_id) REFERENCES orders (id, store_id) ON DELETE RESTRICT');

        // Una rectificativa apunta a una factura del mismo pedido y de la misma tienda
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_rectifies_fk FOREIGN KEY (rectifies_invoice_id, store_id, order_id) REFERENCES invoices (id, store_id, order_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_type_check CHECK (invoice_type IN ('simplified', 'full', 'rectifying'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('issued', 'voided'))");
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_number_check CHECK (number > 0)');

        // Solo las rectificativas indican qué factura rectifican
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_rectifies_check CHECK ((invoice_type = 'rectifying') = (rectifies_invoice_id IS NOT NULL))");

        // Las rectificativas llevan importes negativos; las demás, positivos
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_sign_check CHECK ((invoice_type = 'rectifying' AND subtotal_net <= 0 AND tax_amount <= 0 AND total_gross <= 0) OR (invoice_type <> 'rectifying' AND subtotal_net >= 0 AND tax_amount >= 0 AND total_gross >= 0))");

        // El total siempre cuadra: base más IVA
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_total_check CHECK (total_gross = subtotal_net + tax_amount)');

        // Como mucho una factura emitida por pedido
        DB::statement("CREATE UNIQUE INDEX invoices_one_issued_per_order_unique ON invoices (order_id) WHERE invoice_type <> 'rectifying' AND status = 'issued'");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_id_store_unique');
    }
};