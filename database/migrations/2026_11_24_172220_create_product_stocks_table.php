<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stocks', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 3)->default(0);
            $table->decimal('low_stock_threshold', 10, 3)->nullable();      // aviso de stock bajo
            $table->timestamp('updated_at')->nullable();

            $table->primary(['store_id', 'product_id']);
        });

        DB::statement('ALTER TABLE product_stocks ADD CONSTRAINT product_stocks_quantity_check CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE product_stocks ADD CONSTRAINT products_stocks_threshold_check CHECK (low_stock_threshold IS NULL OR low_stock_threshold >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stocks');
    }
};