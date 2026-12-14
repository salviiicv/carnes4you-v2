<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $originalColumns = [
        'payment_status',
        'fulfillment_status',
        'internal_notes',
        'payment_expires_at',
        'ready_at',
        'expires_at',
        'picked_up_at',
        'paid_at',
        'cancelled_at',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_notes',
        'shipping_address',
        'billing_address',
        'updated_at',
    ];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('cancellation_requested_at')->nullable();

            $table->foreignId('cancellation_requested_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('cancellation_reason', 255)->nullable();
        });

        // La solicitud debe contener todos sus datos o ninguno.
        DB::statement(<<<'SQL'
            ALTER TABLE orders
            ADD CONSTRAINT orders_cancellation_request_check
            CHECK (
                (
                    cancellation_requested_at IS NULL
                    AND cancellation_requested_by IS NULL
                    AND cancellation_reason IS NULL
                )
                OR
                (
                    cancellation_requested_at IS NOT NULL
                    AND cancellation_requested_by IS NOT NULL
                    AND cancellation_reason IS NOT NULL
                    AND btrim(cancellation_reason) <> ''
                )
            )
        SQL);

        // Amplía únicamente las columnas modificables necesarias.
        $this->replaceProtectedColumns([
            ...$this->originalColumns,
            'cancellation_requested_at',
            'cancellation_requested_by',
            'cancellation_reason',
        ]);

        // Una solicitud registrada no puede modificarse ni eliminarse.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION order_cancellation_request_immutable()
            RETURNS trigger AS $$
            BEGIN
                IF OLD.cancellation_requested_at IS NOT NULL
                    AND (
                        NEW.cancellation_requested_at IS DISTINCT FROM OLD.cancellation_requested_at
                        OR NEW.cancellation_requested_by IS DISTINCT FROM OLD.cancellation_requested_by
                        OR NEW.cancellation_reason IS DISTINCT FROM OLD.cancellation_reason
                    )
                THEN
                    RAISE EXCEPTION 'Una solicitud de cancelación registrada no se puede modificar'
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER orders_cancellation_request_immutable
            BEFORE UPDATE ON orders
            FOR EACH ROW
            EXECUTE FUNCTION order_cancellation_request_immutable();
        SQL);
    }

    public function down(): void
    {
        // Evita perder solicitudes de cancelación ya registradas.
        if (DB::table('orders')
            ->whereNotNull('cancellation_requested_at')
            ->exists()) {
            throw new RuntimeException(
                'No se puede revertir la migración porque existen solicitudes de cancelación.'
            );
        }

        DB::statement(
            'DROP TRIGGER orders_cancellation_request_immutable ON orders'
        );

        DB::statement(
            'DROP FUNCTION order_cancellation_request_immutable()'
        );

        DB::statement(
            'ALTER TABLE orders DROP CONSTRAINT orders_cancellation_request_check'
        );

        $this->replaceProtectedColumns($this->originalColumns);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancellation_requested_by');

            $table->dropColumn([
                'cancellation_requested_at',
                'cancellation_reason',
            ]);
        });
    }

    private function replaceProtectedColumns(array $columns): void
    {
        $arguments = implode(', ', array_map(
            fn (string $column) => "'{$column}'",
            $columns
        ));

        DB::statement(
            'DROP TRIGGER orders_protected_columns ON orders'
        );

        DB::statement(
            "CREATE TRIGGER orders_protected_columns
            BEFORE UPDATE ON orders
            FOR EACH ROW
            EXECUTE FUNCTION prevent_update_except({$arguments})"
        );
    }
};