<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->index('parent_id');
        });

        Schema::table('store_opening_hours', function (Blueprint $table) {
            $table->index('store_id');
        });

        // store_user ya tiene la clave primaria (store_id, user_id): falta el índice por user_id
        Schema::table('store_user', function (Blueprint $table) {
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
        });

        Schema::table('store_opening_hours', function (Blueprint $table) {
            $table->dropIndex(['store_id']);
        });

        Schema::table('store_user', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });
    }
};