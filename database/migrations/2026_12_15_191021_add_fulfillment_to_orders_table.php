<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cara terima barang (diantar / ambil sendiri) dan ongkos kirim yang disepakati lewat WhatsApp.
 * Pesanan lama dianggap diantar dengan ongkir 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('fulfillment', 20)->default('delivery')->after('note');
            $table->decimal('shipping_cost', 15, 2)->default(0)->after('fulfillment');
            $table->string('shipping_address', 500)->nullable()->after('shipping_cost');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['fulfillment', 'shipping_cost', 'shipping_address']);
        });
    }
};
