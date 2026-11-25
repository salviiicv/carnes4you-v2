<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('label', 50)->nullable();        // Casa, Trabajo...
            $table->string('recipient_name');
            $table->string('tax_id', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('street');
            $table->string('street_number', 20)->nullable();
            $table->string('floor', 20)->nullable();
            $table->string('door', 20)->nullable();
            $table->string('postal_code', 10);
            $table->string('city');
            $table->string('province');
            $table->string('country', 2)->default('ES');
            $table->text('delivery_notes')->nullable();
            $table->boolean('is_default_shipping')->default(false);
            $table->boolean('is_default_billing')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        // Como mucho una dirección de envío y una de facturación por defecto por usuario
        DB::statement('CREATE UNIQUE INDEX addresses_default_shipping_unique ON addresses (user_id) WHERE is_default_shipping AND deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX addresses_default_billing_unique ON addresses (user_id) WHERE is_default_billing AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};