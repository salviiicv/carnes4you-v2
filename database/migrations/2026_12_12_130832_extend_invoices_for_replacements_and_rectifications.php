<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('replaces_invoice_id')->nullable();
            $table->string('rectification_reason', 255)->nullable();
            $table->timestamp('operation_at')->nullable();
        });

        // La factura sustituida debe pertenecer al mismo pedido y tienda.
        DB::statement('
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_replaces_fk
            FOREIGN KEY (replaces_invoice_id, store_id, order_id)
            REFERENCES invoices (id, store_id, order_id)
            ON DELETE RESTRICT
        ');

        // Incorporamos el estado de factura sustituida.
        DB::statement('
            ALTER TABLE invoices
            DROP CONSTRAINT invoices_status_check
        ');

        DB::statement("
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_status_check
            CHECK (status IN ('issued', 'voided', 'replaced'))
        ");

        // Solo una factura completa puede sustituir a otra factura.
        DB::statement("
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_replaces_check
            CHECK (
                replaces_invoice_id IS NULL
                OR (
                    invoice_type = 'full'
                    AND replaces_invoice_id <> id
                )
            )
        ");

        // Solo las facturas simplificadas pueden quedar sustituidas.
        DB::statement("
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_replaced_status_check
            CHECK (
                status <> 'replaced'
                OR invoice_type = 'simplified'
            )
        ");

        // Las rectificativas deben indicar el motivo de rectificación.
        DB::statement("
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_rectification_reason_check
            CHECK (
                (
                    invoice_type = 'rectifying'
                    AND rectification_reason IS NOT NULL
                    AND btrim(rectification_reason) <> ''
                )
                OR (
                    invoice_type <> 'rectifying'
                    AND rectification_reason IS NULL
                )
            )
        ");

        // Una factura simplificada solo puede sustituirse una vez.
        DB::statement('
            CREATE UNIQUE INDEX invoices_one_replacement_unique
            ON invoices (replaces_invoice_id)
            WHERE replaces_invoice_id IS NOT NULL
        ');

        // El sistema contempla rectificaciones íntegras, no parciales.
        DB::statement("
            CREATE UNIQUE INDEX invoices_one_rectification_unique
            ON invoices (rectifies_invoice_id)
            WHERE invoice_type = 'rectifying'
        ");

        // Las facturas anuladas o sustituidas no pueden reabrirse.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION invoice_status_transition()
            RETURNS trigger AS $$
            BEGIN
                IF OLD.status IN ('voided', 'replaced')
                    AND NEW.status IS DISTINCT FROM OLD.status THEN
                    RAISE EXCEPTION
                        'Una factura anulada o sustituida no se puede reabrir'
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }

    public function down(): void
    {
        // Evitamos perder información fiscal durante una reversión.
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM invoices
                    WHERE status = 'replaced'
                        OR replaces_invoice_id IS NOT NULL
                        OR rectification_reason IS NOT NULL
                        OR operation_at IS NOT NULL
                ) THEN
                    RAISE EXCEPTION
                        'No se puede revertir la migración: existen datos de facturación protegidos';
                END IF;
            END;
            $$;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION invoice_status_transition()
            RETURNS trigger AS $$
            BEGIN
                IF OLD.status = 'voided' AND NEW.status <> 'voided' THEN
                    RAISE EXCEPTION
                        'Una factura anulada no se puede reabrir'
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement('DROP INDEX invoices_one_rectification_unique');
        DB::statement('DROP INDEX invoices_one_replacement_unique');

        DB::statement('
            ALTER TABLE invoices
            DROP CONSTRAINT invoices_rectification_reason_check,
            DROP CONSTRAINT invoices_replaced_status_check,
            DROP CONSTRAINT invoices_replaces_check,
            DROP CONSTRAINT invoices_replaces_fk,
            DROP CONSTRAINT invoices_status_check
        ');

        DB::statement("
            ALTER TABLE invoices
            ADD CONSTRAINT invoices_status_check
            CHECK (status IN ('issued', 'voided'))
        ");

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'replaces_invoice_id',
                'rectification_reason',
                'operation_at',
            ]);
        });
    }
};