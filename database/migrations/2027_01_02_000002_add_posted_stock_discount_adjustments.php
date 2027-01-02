<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok_batches', function (Blueprint $table) {
            $table->string('diskon_untuk', 20)->nullable();
        });

        Schema::create('stock_discount_adjustments', function (Blueprint $table) {
            $table->id();
            $table->uuid('operation_id')->index();
            $table->foreignId('stok_batch_id')->nullable()->constrained('stok_batches')->nullOnDelete();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('obat_id')->constrained('master_obats');
            $table->json('before');
            $table->json('after');
            $table->json('scope');
            $table->text('reason');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_discount_adjustments');
        Schema::table('stok_batches', function (Blueprint $table) {
            $table->dropColumn('diskon_untuk');
        });
    }
};
