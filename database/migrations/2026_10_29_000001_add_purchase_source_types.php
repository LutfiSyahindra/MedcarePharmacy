<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distributors', function (Blueprint $table) {
            // Keep the supplier identity shared with receipts, returns, and payments.
            $table->string('jenis_mitra', 20)->default('distributor')->index();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('jenis_pembelian', 30)->default('purchase_order');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('jenis_pembelian'));
        Schema::table('distributors', function (Blueprint $table) {
            $table->dropIndex(['jenis_mitra']);
            $table->dropColumn('jenis_mitra');
        });
    }
};
