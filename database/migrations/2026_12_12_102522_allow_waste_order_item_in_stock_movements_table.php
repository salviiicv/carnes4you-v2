<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE stock_movements
            DROP CONSTRAINT stock_movements_order_item_check
        ");

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_order_item_check
            CHECK (
                order_item_id IS NULL
                OR movement_type IN ('sale', 'return', 'waste')
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE stock_movements
            DROP CONSTRAINT stock_movements_order_item_check
        ");

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_order_item_check
            CHECK (
                order_item_id IS NULL
                OR movement_type IN ('sale', 'return')
            )
        ");
    }
};