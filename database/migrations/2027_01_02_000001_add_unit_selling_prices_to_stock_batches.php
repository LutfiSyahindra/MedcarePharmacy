<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stok_batches', function (Blueprint $table) {
            $table->json('harga_jual_satuan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stok_batches', function (Blueprint $table) {
            $table->dropColumn('harga_jual_satuan');
        });
    }
};
