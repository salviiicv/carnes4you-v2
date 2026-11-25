<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->smallInteger('weekday');        // 1 = lunes ... 7 = domingo
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE store_opening_hours ADD CONSTRAINT store_opening_hours_weekday_check CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE store_opening_hours ADD CONSTRAINT store_opening_hours_range_check CHECK (closes_at > opens_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('store_opening_hours');
    }
};