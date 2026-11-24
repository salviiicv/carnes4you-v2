<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopping_carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');        // active, converted, abandoned
            $table->timestamps();
        });

        DB::statement("ALTER TABLE shopping_carts ADD CONSTRAINT shopping_carts_status_check CHECK (status IN ('active', 'converted', 'abandoned'))");

        // Solo un carrito activo por usuario
        DB::statement("CREATE UNIQUE INDEX shopping_carts_one_active_unique ON shopping_carts (user_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        Schema::dropIfExists('shopping_carts');
    }
};