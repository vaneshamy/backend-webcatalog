<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

class ProductImageSeeder extends Seeder
{
    /**
     * Ilustrasi produk (render 1200 x 900, rasio 4:3 sama dengan hasil crop di admin) di
     * database/seeders/images/products. Dicocokkan dari awal nama produk; aturan yang lebih
     * spesifik ditulis lebih dulu.
     *
     * @var list<array{0: string, 1: string}> [awalan nama produk, file]
     */
    private const IMAGES = [
        ['Kanal C', 'kanal-c.jpg'],
        ['Reng', 'reng.jpg'],
        ['Genteng Metal Pasir Merah', 'genteng-merah.jpg'],
        ['Genteng Metal Pasir Hitam', 'genteng-hitam.jpg'],
        ['Genteng Metal Glossy', 'genteng-biru.jpg'],
        ['Genteng Metal Classic', 'genteng-coklat.jpg'],
        ['Spandek Transparan', 'spandek-transparan.jpg'],
        ['Spandek 0.30 mm Pasir', 'spandek-pasir.jpg'],
        ['Spandek', 'spandek-warna.jpg'],
        ['Sekrup', 'sekrup.jpg'],
        ['Bracket', 'bracket.jpg'],
        ['Bubungan', 'bubungan.jpg'],
        ['Talang', 'talang.jpg'],
        ['Dynabolt', 'dynabolt.jpg'],
        ['Hollow Plafon 2 x 4', 'hollow-24.jpg'],
        ['Hollow Plafon 4 x 4', 'hollow-44.jpg'],
        ['Wall Angle', 'wall-angle.jpg'],
    ];

    /**
     * Pasang ilustrasi sebagai cover produk yang belum punya gambar. Produk yang sudah punya
     * gambar (mis. diunggah admin) dilewati, jadi aman dijalankan ulang.
     */
    public function run(): void
    {
        Product::query()->doesntHave('images')->each(function (Product $product): void {
            $file = $this->imageFor($product->name);

            if ($file === null) {
                return;
            }

            $path = Storage::disk('public')->putFile('products', new File(database_path("seeders/images/products/{$file}")));
            $product->images()->create(['path' => $path, 'position' => 0]);
        });
    }

    private function imageFor(string $productName): ?string
    {
        foreach (self::IMAGES as [$prefix, $file]) {
            if (str_starts_with($productName, $prefix)) {
                return $file;
            }
        }

        return null;
    }
}
