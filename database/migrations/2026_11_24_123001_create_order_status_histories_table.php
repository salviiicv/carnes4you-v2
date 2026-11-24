<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('status_type', 20);          // payment o fulfillment
            $table->string('from_status', 30)->nullable();      // nulo en el primer estado
            $table->string('to_status', 30);
            $table->foreignId('changed_by')->nullable()->index()->constrained('users')->restrictOnDelete();    // nulo si es automático
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        DB::statement("ALTER TABLE order_status_histories ADD CONSTRAINT order_status_histories_type_check CHECK (status_type IN ('payment','fulfillment'))");
    }
    
    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};