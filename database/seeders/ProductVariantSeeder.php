<?php

namespace Database\Seeders;

use App\Enums\ProductVariantType;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductVariantSeeder extends Seeder
{
    /**
     * Varian warna contoh. Produk yang sudah punya varian dilewati, jadi aman dijalankan ulang.
     * Varian model sebaiknya diisi dari admin karena biasanya ditautkan ke foto produk.
     */
    public function run(): void
    {
        /** @var array<string, list<array{0: string, 1: string}>> $colors [nama, hex] */
        $colors = [
            'Spandek 0.35 mm Warna' => [
                ['Merah Bata', '#9B3B2E'],
                ['Biru Laut', '#2F5D8A'],
                ['Hijau Daun', '#3D6B4F'],
                ['Abu-abu', '#8A8F94'],
            ],
            'Genteng Metal Glossy Biru' => [
                ['Biru Tua', '#1F3A68'],
                ['Biru Muda', '#4F7FB8'],
            ],
        ];

        Product::query()->doesntHave('variants')->whereIn('name', array_keys($colors))->each(
            function (Product $product) use ($colors): void {
                foreach ($colors[$product->name] as $position => [$name, $hex]) {
                    $product->variants()->create([
                        'type' => ProductVariantType::Color,
                        'name' => $name,
                        'color_hex' => $hex,
                        'position' => $position,
                    ]);
                }
            },
        );
    }
}
