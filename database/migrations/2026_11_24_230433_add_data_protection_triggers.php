<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Tablas que nunca se borran ni se vacían
    private array $noDelete = [
        'orders', 'order_items', 'order_payments', 'order_status_histories', 'invoices', 'invoice_tax_lines', 'stock_movements', 'cash_movements', 'tpv_sessions',
    ];

    // Tablas que además nuncas se editan
    private array $noUpdate = [
        'order_items', 'order_status_histories', 'invoice_tax_lines', 'stock_movements', 'cash_movements',
    ];

    // Tablas que solo permiten cambiar estas columnas
    private array $updatableColumns = [
        'orders' => [
            'payment_status', 'fulfillment_status', 'internal_notes', 'payment_expires_at', 'ready_at', 'expires_at', 'picked_up_at', 'paid_at', 'cancelled_at', 'customer_name', 'customer_phone', 'customer_email', 'customer_notes', 'shipping_address', 'billing_address', 'updated_at',
        ],
        'order_payments' => [
            'status', 'paid_at', 'provider_reference', 'updated_at'
        ],
        'invoices' => [
            'status', 'updated_at'
        ],
        'tpv_sessions' => [
            'closed_by', 'closed_at', 'closing_cash', 'expected_cash', 'difference', 'closing_summary', 'notes', 'updated_at',
        ],
    ];

    public function up(): void
    {
        // Bloquea siempre la operación
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION prevent_modification() RETURNS trigger AS $$
        BEGIN
            RAISE EXCEPTION 'Registro protegido: la tabla % no admite la operación %', TG_TABLE_NAME, TG_OP
                USING ERRCODE = 'integrity_constraint_violation';
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        // Permite editar solo las columnas que se pasan como argumentos del trigger
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION prevent_update_except() RETURNS trigger AS $$
        BEGIN
            IF (to_jsonb(NEW) - TG_ARGV) IS DISTINCT FROM (to_jsonb(OLD) - TG_ARGV) THEN
                RAISE EXCEPTION 'Registro protegido: solo se pueden modificar algunas columnas de la tabla %', TG_TABLE_NAME
                    USING ERRCODE = 'integrity_constraint_violation';
            END IF;
            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        // Una sesión de caja cerrada no se toca más
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION tpv_session_closed_inmutable() RETURNS trigger AS $$
        BEGIN
            IF OLD.closed_at IS NOT NULL THEN
                RAISE EXCEPTION 'Usa sesión de caja cerrada no se puede modificar'
                    USING ERRCODE = 'integrity_constraint_violation';
            END IF;
            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        // Una factura anulada no se puede reabrir
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION invoice_status_transition() RETURNS trigger AS $$
        BEGIN
            IF OLD.status = 'voided' AND NEW.status <> 'voided' THEN
                RAISE EXCEPTION 'Una factura anulada no se puede reabrir'
                    USING ERRCODE = 'integrity_constraint_violation';
            END IF;
            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        foreach ($this->noDelete as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION prevent_modification()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION prevent_modification()");
        }

        foreach ($this->noUpdate as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION prevent_modification()");
        }

        foreach ($this->updatableColumns as $table => $columns) {
            $arguments = implode(', ', array_map(fn (string $column) => "'{$column}'", $columns));
            DB::statement("CREATE TRIGGER {$table}_protected_columns BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION prevent_update_except({$arguments})");
        }

        DB::statement('CREATE TRIGGER tpv_sessions_closed_inmutable BEFORE UPDATE ON tpv_sessions FOR EACH ROW EXECUTE FUNCTION tpv_session_closed_inmutable()');
        DB::statement('CREATE TRIGGER invoices_status_transition BEFORE UPDATE ON invoices FOR EACH ROW EXECUTE FUNCTION invoice_status_transition()');
    }

    public function down(): void
    {
        foreach ($this->noDelete as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_no_delete ON {$table}");
            DB::statement("DROP TRIGGER IF EXISTS {$table}_no_truncate ON {$table}");
        }

        foreach ($this->noUpdate as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_no_update ON {$table}");
        }

        foreach (array_keys($this->updatableColumns) as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_protected_columns ON {$table}");
        }

        DB::statement('DROP TRIGGER IF EXISTS tpv_sessions_closed_inmutable ON tpv_sessions');
        DB::statement('DROP TRIGGER IF EXISTS invoices_status_transition ON invoices');

        DB::statement('DROP FUNCTION IF EXISTS prevent_modification()');
        DB::statement('DROP FUNCTION IF EXISTS prevent_update_except()');
        DB::statement('DROP FUNCTION IF EXISTS tpv_session_closed_inmutable()');
        DB::statement('DROP FUNCTION IF EXISTS invoice_status_transition()');
    }
};