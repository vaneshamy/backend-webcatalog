<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat perubahan stok (append-only). `products.stock` tetap menyimpan saldo terkini dan
 * selalu diperbarui dalam transaksi yang sama dengan baris mutasinya.
 * Stok produk yang sudah ada dicatat sebagai mutasi "stok awal" agar setiap angka punya asal-usul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Admin dihapus → riwayat tetap ada, pencatatnya kosong.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Bertanda: positif = masuk, negatif = keluar.
            $table->integer('quantity');
            $table->unsignedInteger('stock_after');
            $table->string('reason', 20);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'id']);
        });

        $now = now();
        DB::table('products')->orderBy('id')->each(fn (object $product) => DB::table('stock_movements')->insert([
            'product_id' => $product->id,
            'user_id' => null,
            'quantity' => $product->stock,
            'stock_after' => $product->stock,
            'reason' => 'initial',
            'note' => 'Stok saat riwayat stok mulai dicatat',
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
