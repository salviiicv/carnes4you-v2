<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->boolean('is_surplus')->default(false);
        });

        // Solo los cobros y reembolsos online de Stripe pueden ser sobrantes.
        DB::statement("
            ALTER TABLE order_payments
            ADD CONSTRAINT order_payments_surplus_check
            CHECK (
                NOT is_surplus
                OR (
                    payment_method = 'card_online'
                    AND provider IS NOT NULL
                    AND provider = 'stripe'
                )
            )
        ");

        // Facilita la búsqueda de cobros sobrantes pendientes de reembolso.
        DB::statement("
            CREATE INDEX order_payments_pending_surplus_index
            ON order_payments (id)
            WHERE is_surplus = true
                AND payment_type = 'payment'
                AND status = 'captured'
        ");

        // Se amplían las columnas modificables sin retirar las protecciones existentes.
        DB::statement('DROP TRIGGER order_payments_protected_columns ON order_payments');

        DB::statement("
            CREATE TRIGGER order_payments_protected_columns
            BEFORE UPDATE ON order_payments
            FOR EACH ROW EXECUTE FUNCTION prevent_update_except(
                'status', 'paid_at', 'provider_reference',
                'updated_at', 'is_surplus'
            )
        ");

        // Solo se permite clasificar un cobro como sobrante al confirmarlo.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION order_payment_surplus_transition()
            RETURNS trigger AS $$
            BEGIN
                IF NEW.is_surplus IS DISTINCT FROM OLD.is_surplus THEN
                    IF NOT (
                        OLD.is_surplus = false
                        AND NEW.is_surplus = true
                        AND OLD.payment_type = 'payment'
                        AND OLD.status IN ('pending', 'failed')
                        AND NEW.status = 'captured'
                    ) THEN
                        RAISE EXCEPTION 'No se puede modificar la clasificación de un cobro confirmado'
                            USING ERRCODE = 'integrity_constraint_violation';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement("
            CREATE TRIGGER order_payments_surplus_transition
            BEFORE UPDATE ON order_payments
            FOR EACH ROW EXECUTE FUNCTION order_payment_surplus_transition()
        ");
    }

    public function down(): void
    {
        // Evita perder la clasificación de cobros sobrantes ya registrados.
        if (DB::table('order_payments')->where('is_surplus', true)->exists()) {
            throw new RuntimeException(
                'No se puede revertir la migración mientras existan cobros sobrantes registrados.'
            );
        }

        DB::statement('DROP TRIGGER order_payments_surplus_transition ON order_payments');
        DB::statement('DROP FUNCTION order_payment_surplus_transition()');

        DB::statement('DROP TRIGGER order_payments_protected_columns ON order_payments');

        DB::statement("
            CREATE TRIGGER order_payments_protected_columns
            BEFORE UPDATE ON order_payments
            FOR EACH ROW EXECUTE FUNCTION prevent_update_except(
                'status', 'paid_at', 'provider_reference', 'updated_at'
            )
        ");

        DB::statement('DROP INDEX order_payments_pending_surplus_index');

        DB::statement('
            ALTER TABLE order_payments
            DROP CONSTRAINT order_payments_surplus_check
        ');

        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropColumn('is_surplus');
        });
    }
};