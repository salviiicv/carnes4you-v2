<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_item_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('store_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedBigInteger('batch_id');

            $table->decimal('quantity', 10, 3);

            $table->string('status', 20)->default('active');

            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['order_item_id', 'batch_id'],
                'stock_reservations_item_batch_unique'
            );

            $table->index(
                ['store_id', 'product_id', 'status'],
                'stock_reservations_stock_status_index'
            );

            $table->index(
                ['batch_id', 'status'],
                'stock_reservations_batch_status_index'
            );
        });

        DB::statement("
            ALTER TABLE stock_reservations
            ADD CONSTRAINT stock_reservations_batch_fk
            FOREIGN KEY (batch_id, store_id, product_id)
            REFERENCES product_batches (id, store_id, product_id)
            ON DELETE RESTRICT
        ");

        DB::statement("
            ALTER TABLE stock_reservations
            ADD CONSTRAINT stock_reservations_quantity_check
            CHECK (quantity > 0)
        ");

        DB::statement("
            ALTER TABLE stock_reservations
            ADD CONSTRAINT stock_reservations_status_check
            CHECK (
                status IN ('active', 'consumed', 'released')
            )
        ");

        DB::statement("
            ALTER TABLE stock_reservations
            ADD CONSTRAINT stock_reservations_dates_check
            CHECK (
                (
                    status = 'active'
                    AND consumed_at IS NULL
                    AND released_at IS NULL
                )
                OR
                (
                    status = 'consumed'
                    AND consumed_at IS NOT NULL
                    AND released_at IS NULL
                )
                OR
                (
                    status = 'released'
                    AND consumed_at IS NULL
                    AND released_at IS NOT NULL
                )
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};