<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satuan jual produk (batang, lembar, dus, ...). Item pesanan menyalinnya seperti nama & harga,
     * agar nota lama tidak berubah saat satuan produk diganti.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 20)->default('pcs')->after('price');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('unit', 20)->default('pcs')->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('unit');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('unit');
        });
    }
};
