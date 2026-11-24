<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku', 50)->nullable()->unique();
            $table->string('barcode', 50)->nullable()->unique();
            $table->string('short_description')->nullable();
            $table->text('description')->nullable();
            $table->string('unit_type', 10);                       // kg o unit
            $table->boolean('is_pack')->default(false);
            $table->text('pack_contents')->nullable();
            $table->jsonb('allergens')->default('[]');
            $table->decimal('price_net', 10, 4);                   // sin IVA, por kg o por unidad
            $table->decimal('vat_rate', 4, 2)->default(10.00);
            $table->decimal('cost_price', 10, 4)->nullable();
            $table->decimal('min_quantity', 10, 3)->default(1);
            $table->decimal('step_quantity', 10, 3)->default(1);
            $table->string('origin')->nullable();
            $table->string('storage_notes')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);           // visible en la web
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("ALTER TABLE products ADD CONSTRAINT products_unit_type_check CHECK (unit_type IN ('kg', 'unit'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_net_check CHECK (price_net >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_cost_price_check CHECK (cost_price IS NULL OR cost_price >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_vat_rate_check CHECK (vat_rate BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_min_quantity_check CHECK (min_quantity > 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_step_quantity_check CHECK (step_quantity > 0)');

        // Un pack es un producto por unidad, y solo los packs llevan contenido
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_pack_unit_check CHECK (NOT is_pack OR unit_type = 'unit')");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_pack_contents_check CHECK (is_pack OR pack_contents IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};