<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();       // por ejemplo SEV01
            $table->string('name');
            $table->string('legal_name');       // datos fiscales de las facturas
            $table->string('tax_id', 20);
            $table->string('street');
            $table->string('postal_code', 10);
            $table->string('city');
            $table->string('province');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('timezone', 50)->default('Europe/Madrid');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};