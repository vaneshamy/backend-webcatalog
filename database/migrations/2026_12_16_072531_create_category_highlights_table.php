<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keunggulan per kategori (ikon + judul + keterangan): tampil di detail semua produk
     * kategori itu dan di header katalog saat difilter per kategori.
     */
    public function up(): void
    {
        Schema::create('category_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('icon', 30);
            $table->string('title', 60);
            $table->string('description', 160)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['category_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_highlights');
    }
};
