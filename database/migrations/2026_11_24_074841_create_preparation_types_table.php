<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preparation_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('extra_price_net', 10, 4)->default(0);      // extra por línea, sin IVA
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE preparation_types ADD CONSTRAINT preparation_types_extra_price_check CHECK (extra_price_net >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('preparation_types');
    }
};