<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('batch_id')->nullable()->index();        // su clave ajena es compuesta
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();       // quién lo hizo
            $table->foreignId('order_item_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('movement_type', 20);        // purchase, sale, return, waste, adjustement
            $table->decimal('quantity', 10, 3);
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // El lote debe ser de la misma tienda y del mismo producto que el movimiento (con batch_id nulo no se comprueba)
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_batch_fk FOREIGN KEY (batch_id, store_id, product_id) REFERENCES product_batches (id, store_id, product_id) ON DELETE RESTRICT');
        
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (movement_type IN ('purchase', 'sale', 'return', 'waste', 'adjustement'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_check CHECK (quantity <> 0)');

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_sign_check CHECK((movement_type IN ('purchase','return') AND quantity > 0) OR (movement_type IN ('sale','waste') AND quantity < 0) OR movement_type = 'adjustement')");

        // Solo ventas y devoluciones se refieren a una línea de pedido
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_order_item_check CHECK (order_item_id IS NULL OR movement_type IN ('sale','return'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};