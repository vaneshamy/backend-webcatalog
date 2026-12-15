<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Produk kini bisa punya beberapa gambar. Urutan disimpan di `position`;
 * gambar dengan posisi terkecil adalah cover. Gambar tunggal lama (products.image_path)
 * dipindahkan sebagai cover agar tidak ada data yang hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'position']);
        });

        $now = now();
        DB::table('products')->whereNotNull('image_path')->orderBy('id')
            ->each(fn (object $product) => DB::table('product_images')->insert([
                'product_id' => $product->id,
                'path' => $product->image_path,
                'position' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });

        // Hanya cover yang bisa dikembalikan ke skema satu gambar.
        DB::table('product_images')->orderBy('product_id')->orderBy('position')->orderBy('id')
            ->get()
            ->unique('product_id')
            ->each(fn (object $image) => DB::table('products')
                ->where('id', $image->product_id)
                ->update(['image_path' => $image->path]));

        Schema::dropIfExists('product_images');
    }
};
