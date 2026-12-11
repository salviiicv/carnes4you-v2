<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_sign_check');

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_type_check
            CHECK (
                movement_type IN (
                    'purchase', 'sale', 'return', 'waste', 'adjustment'
                )
            )
        ");

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_sign_check
            CHECK (
                (movement_type IN ('purchase', 'return') AND quantity > 0)
                OR (movement_type IN ('sale', 'waste') AND quantity < 0)
                OR movement_type = 'adjustment'
            )
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_check');

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_sign_check');

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_type_check
            CHECK (
                movement_type IN (
                    'purchase', 'sale', 'return', 'waste', 'adjustement'
                )
            )
        ");

        DB::statement("
            ALTER TABLE stock_movements
            ADD CONSTRAINT stock_movements_sign_check
            CHECK (
                (movement_type IN ('purchase', 'return') AND quantity > 0)
                OR (movement_type IN ('sale', 'waste') AND quantity < 0)
                OR movement_type = 'adjustement'
            )
        ");
    }
};