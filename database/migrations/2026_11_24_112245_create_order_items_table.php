<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->string('product_name');         // copia
            $table->string('sku', 50)->nullable();      // copia
            $table->string('unit_type', 10);        // copia: kg o unit
            $table->foreignId('preparation_type_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('preparation_name')->nullable();         // copia
            $table->decimal('preparation_price_net', 10, 4)->default(0);        // copia del extra
            $table->string('notes')->nullable();        // notas del cliente para esta linea
            $table->decimal('quantity', 10, 3);         // cantidad exacta pedida y cobrada
            $table->decimal('unit_price_net', 10, 4);       // copia del precio sin IVA
            $table->decimal('vat_rate', 4, 2);      // copia del IVA
            $table->decimal('cost_price', 10, 4)->nullable();       // copia del coste
            $table->decimal('discount_net', 10, 2)->default(0);        // parte del descuento asignada a la línea
            $table->decimal('total_net', 10, 2);
            $table->decimal('total_vat', 10, 2);
            $table->decimal('total_gross', 10, 2);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_unit_type_check CHECK (unit_type IN ('kg','unit'))");
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_vat_rate_check CHECK (vat_rate BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_price_check CHECK (unit_price_net >= 0 AND preparation_price_net >= 0 AND discount_net >= 0 AND (cost_price IS NULL OR cost_price >= 0))');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_totals_check CHECK (total_net >= 0 AND total_vat >= 0 AND total_gross >= 0)');

        // El total de la línea siempre cuadra: neto + IVA
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_gross_check CHECK (total_gross = total_net + total_vat)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};