<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->decimal('delivery_fee_net', 10, 2);     // sin IVA
            $table->decimal('free_over_amount', 10, 2)->nullable();     // envío gratis a partir de este importe
            $table->decimal('min_order_amount', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_fee_check CHECK (delivery_fee_net >= 0)');
        DB::statement('ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_free_over_check CHECK (free_over_amount IS NULL OR free_over_amount >= 0)');
        DB::statement('ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_min_order_check CHECK (min_order_amount IS NULL OR min_order_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_zones');
    }
};