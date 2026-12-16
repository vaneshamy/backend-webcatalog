<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Produk tersebar di semua status agar perbedaan admin dan katalog langsung terlihat.
     * Jalankan setelah CategorySeeder. Produk yang sudah ada (berdasarkan nama) dilewati, jadi
     * aman dijalankan ulang tanpa menimpa stok yang sudah tercatat di riwayat stok.
     */
    public function run(): void
    {
        /** @var list<array{0: string, 1: string, 2: int, 3: int, 4: ProductStatus, 5: string}> $products */
        $products = [
            ['Rangka Atap', 'Kanal C 75 x 0.75 mm', 98000, 240, ProductStatus::Published, 'batang'],
            ['Rangka Atap', 'Kanal C 75 x 1.00 mm', 128000, 150, ProductStatus::Published, 'batang'],
            ['Rangka Atap', 'Kanal C 100 x 1.00 mm', 165000, 80, ProductStatus::Published, 'batang'],
            ['Rangka Atap', 'Kanal C 75 x 0.65 mm', 86000, 0, ProductStatus::Published, 'batang'],
            ['Rangka Atap', 'Kanal C 150 x 1.20 mm', 245000, 20, ProductStatus::Draft, 'batang'],
            ['Reng', 'Reng 30 x 0.45 mm', 42000, 500, ProductStatus::Published, 'batang'],
            ['Reng', 'Reng 35 x 0.50 mm', 48000, 320, ProductStatus::Published, 'batang'],
            ['Reng', 'Reng 30 x 0.35 mm', 36000, 0, ProductStatus::Archived, 'batang'],
            ['Genteng Metal', 'Genteng Metal Pasir Merah', 38000, 900, ProductStatus::Published, 'lembar'],
            ['Genteng Metal', 'Genteng Metal Pasir Hitam', 38000, 640, ProductStatus::Published, 'lembar'],
            ['Genteng Metal', 'Genteng Metal Glossy Biru', 41000, 210, ProductStatus::Draft, 'lembar'],
            ['Genteng Metal', 'Genteng Metal Classic Coklat', 35000, 0, ProductStatus::Archived, 'lembar'],
            ['Spandek', 'Spandek 0.30 mm Pasir', 65000, 400, ProductStatus::Published, 'lembar'],
            ['Spandek', 'Spandek 0.35 mm Warna', 72000, 260, ProductStatus::Published, 'lembar'],
            ['Spandek', 'Spandek Transparan', 95000, 60, ProductStatus::Draft, 'lembar'],
            ['Aksesoris', 'Sekrup Roofing 10 x 19 (isi 1000)', 185000, 75, ProductStatus::Published, 'dus'],
            ['Aksesoris', 'Bracket L Baja Ringan', 3500, 3000, ProductStatus::Published, 'pcs'],
            ['Aksesoris', 'Bubungan Genteng Metal', 28000, 140, ProductStatus::Published, 'batang'],
            ['Aksesoris', 'Talang Jurai Galvalum', 52000, 0, ProductStatus::Draft, 'batang'],
            ['Aksesoris', 'Dynabolt 10 mm (isi 50)', 95000, 40, ProductStatus::Archived, 'pak'],
            ['Plafon', 'Hollow Plafon 2 x 4 x 0.30 mm', 24000, 600, ProductStatus::Published, 'batang'],
            ['Plafon', 'Hollow Plafon 4 x 4 x 0.30 mm', 32000, 450, ProductStatus::Published, 'batang'],
            ['Plafon', 'Wall Angle Plafon 0.30 mm', 15000, 380, ProductStatus::Published, 'batang'],
        ];

        $categoryIds = Category::query()->pluck('id', 'name');

        foreach ($products as $index => [$category, $name, $price, $stock, $status, $unit]) {
            $product = Product::query()->firstOrCreate(['name' => $name], [
                'category_id' => $categoryIds[$category],
                'price' => $price,
                'unit' => $unit,
                'stock' => $stock,
                'description' => "{$name}, produk Kencana, ahlinya baja ringan. Kualitas terjamin untuk konstruksi rumah dan bangunan.",
                'status' => $status,
            ]);

            // Tanggal dibuat bertahap agar urutan "produk terbaru" terlihat wajar.
            if ($product->wasRecentlyCreated) {
                $product->forceFill(['created_at' => now()->subDays(count($products) - $index)])->saveQuietly();
            }
        }
    }
}
