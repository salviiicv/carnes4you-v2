<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tpv_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('tpv_terminal_id')->index();     // su clave ajena es compuesta (abajo)
            $table->foreignId('opened_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('starting_cash', 10, 2);        // fondo inicial
            $table->decimal('closing_cash', 10, 2)->nullable();         // efectivo contado al cerrar
            $table->decimal('expected_cash', 10, 2)->nullable();        // fondo + cobros en efectivo +- movimientos
            $table->decimal('difference', 10, 2)->nullable();       // contado menos esperado
            $table->jsonb('closing_summary')->nullable();       // resumen por método de pago
            $table->text('notes')->nullable();
            $table->timestamps();

            // Necesario para la clave ajena compuesta de orders
            $table->unique(['id', 'store_id']);
        });

        // La sesión debe ser de la misma tienda que su terminal
        DB::statement('ALTER TABLE tpv_sessions ADD CONSTRAINT tpv_sessions_terminal_store_fk FOREIGN KEY (tpv_terminal_id, store_id) REFERENCES tpv_terminals (id, store_id) ON DELETE RESTRICT');

        // Solo una sesión abierta por terminal
        DB::statement('CREATE UNIQUE INDEX tpv_sessions_one_open_unique ON tpv_sessions (tpv_terminal_id) WHERE closed_at IS NULL');

        DB::statement('ALTER TABLE tpv_sessions ADD CONSTRAINT tpv_sessions_closed_after_opened_check CHECK (closed_at IS NULL OR closed_at > opened_at)');
        DB::statement('ALTER TABLE tpv_sessions ADD CONSTRAINT tpv_sessions_starting_cash_check CHECK (starting_cash >= 0)');
        DB::statement('ALTER TABLE tpv_sessions ADD CONSTRAINT tpv_sessions_closing_cash_check CHECK (closing_cash IS NULL OR closing_cash >= 0)');

        // O la sesión está abierta (datos de cierre nulos) o está cerrada (todos rellenos)
        DB::statement('ALTER TABLE tpv_sessions ADD CONSTRAINT tpv_sessions_closing_consistency_check CHECK ((closed_at IS NULL AND closed_by IS NULL AND closing_cash IS NULL AND expected_cash IS NULL AND difference IS NULL) OR (closed_at IS NOT NULL AND closed_by IS NOT NULL AND closing_cash IS NOT NULL AND expected_cash IS NOT NULL AND difference IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('tpv_sessions');
    }
};