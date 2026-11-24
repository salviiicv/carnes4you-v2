<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->smallInteger('weekday');       // 1 = lunes ... 7 = domingo
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('max_orders');      // pedidos máximos por franja
            $table->integer('cutoff_hours')->default(0);        // horas de antelación para pedir
            $table->boolean('is_active')->default(true);
        });

        DB::statement('ALTER TABLE delivery_slots ADD CONSTRAINT delivery_slots_weekday_check CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE delivery_slots ADD CONSTRAINT delivery_slots_range_check CHECK (end_time > start_time)');
        DB::statement('ALTER TABLE delivery_slots ADD CONSTRAINT delivery_slots_max_orders_check CHECK (max_orders > 0)');
        DB::statement('ALTER TABLE delivery_slots ADD CONSTRAINT delivery_slots_cutoff_check CHECK (cutoff_hours >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_slots');
    }
};