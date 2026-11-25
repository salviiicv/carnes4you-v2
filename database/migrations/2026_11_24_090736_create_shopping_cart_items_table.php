<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopping_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopping_cart_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('preparation_type_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 3);
            $table->string('notes')->nullable();        // grosor 1cm, sin grasa...
            $table->timestamps();
        });

        DB::statement('ALTER TABLE shopping_cart_items ADD CONSTRAINT shopping_cart_items_quantity_check CHECK (quantity > 0)');

        // Única por (carrito, producto, preparación) tratando los nulos como iguales
        DB::statement('CREATE UNIQUE INDEX shopping_cart_items_unique ON shopping_cart_items (shopping_cart_id, product_id, preparation_type_id) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        Schema::dropIfExists('shopping_cart_items');
    }
};