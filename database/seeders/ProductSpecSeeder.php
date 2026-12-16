<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSpecSeeder extends Seeder
{
    /**
     * Spesifikasi contoh untuk produk dari ProductSeeder, diturunkan dari nama produk.
     * Produk yang sudah punya spesifikasi dilewati, jadi aman dijalankan ulang.
     */
    public function run(): void
    {
        Product::query()->with('category')->doesntHave('specs')->each(function (Product $product): void {
            $specs = $this->specsFor($product->category->name, $product->name);

            $product->specs()->createMany(array_map(
                fn (array $spec, int $position) => [
                    'label' => $spec[0],
                    'value' => $spec[1],
                    'is_key' => $spec[2] ?? false,
                    'position' => $position,
                ],
                $specs,
                array_keys($specs),
            ));
        });
    }

    /**
     * @return list<array{0: string, 1: string, 2?: bool}> [label, nilai, spesifikasi kunci?]
     */
    private function specsFor(string $category, string $name): array
    {
        $thickness = preg_match('/([\d.]+)\s*mm/', $name, $match) ? "{$match[1]} mm" : null;

        return match ($category) {
            'Rangka Atap' => preg_match('/Kanal C (\d+) x/', $name, $size) ? [
                ['Tinggi profil', "{$size[1]} mm", true],
                ['Ketebalan', (string) $thickness, true],
                ['Panjang', '6 m', true],
                ['Mutu baja', 'G550', true],
                ['Lapisan', 'Zinc-Aluminium AZ100'],
                ['Fungsi', 'Kuda-kuda & rangka utama atap'],
            ] : [],
            'Reng' => preg_match('/Reng (\d+) x/', $name, $size) ? [
                ['Lebar', "{$size[1]} mm", true],
                ['Ketebalan', (string) $thickness, true],
                ['Panjang', '6 m', true],
                ['Mutu baja', 'G550', true],
                ['Lapisan', 'Zinc-Aluminium AZ100'],
                ['Fungsi', 'Dudukan penutup atap'],
            ] : [],
            'Genteng Metal' => [
                ['Ketebalan', '0.30 mm', true],
                ['Ukuran efektif', '76 x 80 cm', true],
                ['Kebutuhan', '± 1,6 lembar/m²', true],
                ['Permukaan', str_contains($name, 'Pasir') ? 'Berpasir' : 'Glossy', true],
                ['Warna', trim((string) preg_replace('/^Genteng Metal (Pasir|Glossy|Classic)?/', '', $name))],
            ],
            'Spandek' => [
                ['Ketebalan', $thickness ?? '0.30 mm', true],
                ['Lebar efektif', '1 m', true],
                ['Panjang', 'Potong sesuai pesanan', true],
                ['Permukaan', str_contains($name, 'Pasir') ? 'Berpasir' : (str_contains($name, 'Transparan') ? 'Transparan' : 'Warna'), true],
            ],
            'Aksesoris' => match (true) {
                str_starts_with($name, 'Sekrup') => [
                    ['Ukuran', '10 x 19 mm', true],
                    ['Isi', '1.000 pcs', true],
                    ['Ujung', 'Mata bor', true],
                ],
                str_starts_with($name, 'Dynabolt') => [
                    ['Diameter', '10 mm', true],
                    ['Isi', '50 pcs', true],
                ],
                str_starts_with($name, 'Bubungan') => [
                    ['Panjang', '60 cm', true],
                    ['Ketebalan', '0.30 mm', true],
                ],
                default => [],
            },
            'Plafon' => preg_match('/Hollow Plafon (\d+) x (\d+)/', $name, $size) ? [
                ['Penampang', "{$size[1]}0 x {$size[2]}0 mm", true],
                ['Ketebalan', (string) $thickness, true],
                ['Panjang', '4 m', true],
                ['Lapisan', 'Zinc-Aluminium AZ100'],
                ['Fungsi', 'Rangka plafon gypsum & GRC'],
            ] : (str_starts_with($name, 'Wall Angle') ? [
                ['Ukuran', '20 x 20 mm', true],
                ['Ketebalan', (string) $thickness, true],
                ['Panjang', '4 m', true],
                ['Fungsi', 'Penahan plafon di tepi dinding'],
            ] : []),
            default => [],
        };
    }
}
