<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        CREATE FUNCTION stock_reservation_status_transition()
        RETURNS trigger AS $$
        BEGIN
            IF TG_OP = 'INSERT' THEN
                IF NEW.status IS DISTINCT FROM 'active' THEN
                    RAISE EXCEPTION 'Una reserva debe crearse en estado activo'
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END IF;

            IF OLD.status <> 'active' THEN
                RAISE EXCEPTION 'Una reserva consumida o liberada no se puede modificar'
                    USING ERRCODE = 'integrity_constraint_violation';
            END IF;

            IF NEW.status NOT IN ('consumed', 'released') THEN
                RAISE EXCEPTION 'La transición de estado de la reserva no es válida'
                    USING ERRCODE = 'integrity_constraint_violation';
            END IF;

            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        DB::statement("
            CREATE TRIGGER stock_reservations_no_delete
            BEFORE DELETE ON stock_reservations
            FOR EACH ROW
            EXECUTE FUNCTION prevent_modification()
        ");

        DB::statement("
            CREATE TRIGGER stock_reservations_no_truncate
            BEFORE TRUNCATE ON stock_reservations
            FOR EACH STATEMENT
            EXECUTE FUNCTION prevent_modification()
        ");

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

        DB::statement("
            CREATE TRIGGER stock_reservations_status_transition
            BEFORE INSERT OR UPDATE ON stock_reservations
            FOR EACH ROW
            EXECUTE FUNCTION stock_reservation_status_transition()
        ");
    }

    public function down(): void
    {
        DB::statement('
            DROP TRIGGER IF EXISTS stock_reservations_no_delete
            ON stock_reservations
        ');

        DB::statement('
            DROP TRIGGER IF EXISTS stock_reservations_no_truncate
            ON stock_reservations
        ');

        DB::statement('
            DROP TRIGGER IF EXISTS stock_reservations_protected_columns
            ON stock_reservations
        ');

        DB::statement('
            DROP TRIGGER IF EXISTS stock_reservations_status_transition
            ON stock_reservations
        ');

        DB::statement('
            DROP FUNCTION IF EXISTS stock_reservation_status_transition()
        ');
    }
};