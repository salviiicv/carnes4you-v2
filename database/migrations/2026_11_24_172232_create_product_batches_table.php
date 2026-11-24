<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->string('batch_code', 50);
            $table->string('origin')->nullable();
            $table->date('received_at');
            $table->date('expires_at')->nullable()->index();
            $table->decimal('quantity_received', 10, 3);
            $table->decimal('quantity_remaining', 10, 3);
            $table->decimal('cost_price', 10, 4)->nullable();
            $table->timestamps();

            // Un código de lote no se repite en la misma tienda y producto
            $table->unique(['store_id', 'product_id', 'batch_code']);

            // Necesario para la clave ajena compuesta de stock_movements
            $table->unique(['id', 'store_id', 'product_id']);
        });

        DB::statement('ALTER TABLE product_batches ADD CONSTRAINT product_batches_received_check CHECK (quantity_received > 0)');
        DB::statement('ALTER TABLE product_batches ADD CONSTRAINT product_batches_remaining_check CHECK (quantity_remaining >= 0 AND quantity_remaining <= quantity_received)');
        DB::statement('ALTER TABLE product_batches ADD CONSTRAINT product_batches_cost_check CHECK (cost_price IS NULL OR cost_price >= 0)');
        DB::statement('ALTER TABLE product_batches ADD CONSTRAINT product_batches_expiry_check CHECK (expires_at IS NULL OR expires_at >= received_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_batches');
    }
};