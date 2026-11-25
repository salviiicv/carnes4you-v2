<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        // Valores iniciales: la aplicación los necesita siempre
        $now = now();
        DB::table('settings')->insert([
            ['key' => 'delivery_enabled', 'value' => 'false', 'updated_at' => $now],
            ['key' => 'online_payment_minutes', 'value' => '30', 'updated_at' => $now],
            ['key' => 'pickup_hold_hours', 'value' => '24', 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};