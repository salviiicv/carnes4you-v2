<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closed_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('closed_on');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        // Único por (tienda, fecha) tratando los nulos como iguales
        DB::statement('CREATE UNIQUE INDEX closed_dates_store_date_unique ON closed_dates (store_id, closed_on) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_dates');
    }
};