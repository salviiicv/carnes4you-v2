<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\db;

return new class extends Migration
{
    public function up(): void
    {
        // Una categoría no puede er su propia categoría superior
        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_parent_not_self_check CHECK (parent_id IS NULL OR parent_id <> id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE categories DROP CONSTRAINT categories_parent_not_self_check');
    }
};