<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Quitamos el único por defecto: lo sustituimos por uno sin mayúsculas
            $table->dropUnique('users_email_unique');
            
            // Clientes de mostrador sin email y empleados que solo usan PIN
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();

            $table->string('surname')->nullable()->after('name');
            $table->string('phone', 30)->nullable();
            $table->string('role', 20)->default('customer');

            // Identificación en el TPV
            $table->string('employee_code', 20)->nullable()->unique();
            $table->string('pin_hash')->nullable();
            $table->smallInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();

            $table->boolean('is_active')->default(true);

            // RGPD (Protección de datos)
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('marketing_opt_in_at')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('anonymized_at')->nullable();

            $table->softDeletes();
        });

        // Email único sin distinguir mayúsculas (los nulos se permiten)
        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('customer', 'employee', 'admin'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement('DROP INDEX users_email_lower_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'surname', 'phone', 'role', 'employee_code', 'pin_hash', 'pin_failed_attempts', 'pin_locked_until', 'is_active', 'terms_accepted_at', 'marketing_opt_in_at', 'internal_notes', 'anonymized_at',
            ]);
            $table->string('email')->nullable(false)->unique()->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};