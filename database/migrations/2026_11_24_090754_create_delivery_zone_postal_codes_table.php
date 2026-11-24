<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zone_postal_codes', function (Blueprint $table) {
            $table->string('postal_code', 10)->primary();
            $table->foreignId('delivery_zone_id')->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_zone_postal_codes');
    }
};