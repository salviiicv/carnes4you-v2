<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_tax_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('vat_rate', 4, 2);
            $table->decimal('taxable_base', 10, 2);
            $table->decimal('tax_amount', 10, 2);

            // Un solo desglose por tipo de IVA en cada factura
            $table->unique(['invoice_id', 'vat_rate']);
        });

        DB::statement('ALTER TABLE invoice_tax_lines ADD CONSTRAINT invoice_tax_lines_vat_rate_check CHECK (vat_rate BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_tax_lines');
    }
};