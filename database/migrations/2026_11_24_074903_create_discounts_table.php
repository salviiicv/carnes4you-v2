<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->decimal('amount', 10, 2);       // euros o porcentaje, según is_percentaje
            $table->boolean('is_percentage')->default(false);
            $table->decimal('min_order_amount', 10, 2)->nullable();
            $table->integer('max_uses')->nullable();        // nulo = sin límite
            $table->integer('uses_count')->default(0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_percentage_check CHECK (NOT is_percentage OR amount <= 100)');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_min_order_check CHECK (min_order_amount IS NULL OR min_order_amount >= 0)');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_max_uses_check CHECK (max_uses IS NULL OR max_uses > 0)');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_uses_count_check CHECK (uses_count >= 0 AND (max_uses IS NULL OR uses_count <= max_uses))');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_validity_check CHECK (valid_from IS NULL OR valid_until IS NULL OR valid_until > valid_from)');
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};