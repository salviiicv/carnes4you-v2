<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->string('resolution_type', 20)->nullable();

            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('resolution_reason', 255)->nullable();
        });

        DB::statement("
            ALTER TABLE stock_reservations
            ADD CONSTRAINT stock_reservations_resolution_check
            CHECK (
                (
                    resolution_type IS NULL
                    AND resolved_by IS NULL
                    AND resolution_reason IS NULL
                )
                OR
                (
                    status = 'released'
                    AND resolution_type IS NOT NULL
                    AND resolution_type IN ('recovered', 'waste')
                    AND resolved_by IS NOT NULL
                    AND resolution_reason IS NOT NULL
                    AND btrim(resolution_reason) <> ''
                )
            )
        ");

        DB::statement("
            DROP TRIGGER stock_reservations_protected_columns
            ON stock_reservations
        ");

        DB::statement("
            CREATE TRIGGER stock_reservations_protected_columns
            BEFORE UPDATE ON stock_reservations
            FOR EACH ROW
            EXECUTE FUNCTION prevent_update_except(
                'status',
                'consumed_at',
                'released_at',
                'resolution_type',
                'resolved_by',
                'resolution_reason',
                'updated_at'
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            DROP TRIGGER stock_reservations_protected_columns
            ON stock_reservations
        ");

        DB::statement("
            ALTER TABLE stock_reservations
            DROP CONSTRAINT stock_reservations_resolution_check
        ");

        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->dropForeign(['resolved_by']);

            $table->dropColumn([
                'resolution_type',
                'resolved_by',
                'resolution_reason',
            ]);
        });

        DB::statement("
            CREATE TRIGGER stock_reservations_protected_columns
            BEFORE UPDATE ON stock_reservations
            FOR EACH ROW
            EXECUTE FUNCTION prevent_update_except(
                'status',
                'consumed_at',
                'released_at',
                'updated_at'
            )
        ");
    }
};