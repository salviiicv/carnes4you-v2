<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tpv_terminals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('device_token_hash')->unique();      // hash del token del equipo, nunca el token
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            // Nombre único dentro de cada tienda
            $table->unique(['store_id', 'name']);

            // Necesario para las claves ajenas compuestas (integridad entre tiendas)
            $table->unique(['id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tpv_terminals');
    }
};