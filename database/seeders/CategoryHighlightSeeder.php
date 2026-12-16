<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategoryHighlightSeeder extends Seeder
{
    /**
     * Keunggulan contoh untuk kategori dari CategorySeeder. Kategori yang sudah punya
     * keunggulan dilewati, jadi aman dijalankan ulang.
     */
    public function run(): void
    {
        /** @var array<string, list<array{0: string, 1: string, 2: string}>> $highlights [ikon, judul, keterangan] */
        $highlights = [
            'Rangka Atap' => [
                ['shield', 'Tidak dimakan rayap', 'Baja tidak lapuk atau keropos seperti kayu.'],
                ['cloud', 'Tahan karat', 'Lapisan zinc-aluminium melindungi dari hujan dan udara lembap.'],
                ['wrench', 'Pemasangan cepat', 'Bobot ringan dan sambungan sekrup mempercepat pengerjaan.'],
                ['verified', 'Mutu terukur', 'Baja G550 dengan ketebalan sesuai label.'],
            ],
            'Reng' => [
                ['check-circle', 'Lurus & presisi', 'Jarak antar-reng mudah dibuat seragam.'],
                ['cloud', 'Tahan karat', 'Dilapisi zinc-aluminium untuk pemakaian jangka panjang.'],
                ['wrench', 'Mudah dipotong', 'Cukup gerinda atau gunting baja di lokasi proyek.'],
            ],
            'Genteng Metal' => [
                ['sun', 'Tahan cuaca', 'Permukaan berlapis tetap awet di bawah panas dan hujan.'],
                ['palette', 'Pilihan warna', 'Tersedia beberapa warna dan tekstur pasir.'],
                ['box', 'Ringan', 'Beban atap lebih kecil sehingga rangka lebih hemat.'],
                ['wrench', 'Cepat dipasang', 'Ukuran lembar besar, jumlah sambungan lebih sedikit.'],
            ],
            'Spandek' => [
                ['bolt', 'Kokoh untuk bentang lebar', 'Profil gelombang menambah kekakuan lembaran.'],
                ['hammer', 'Potong sesuai pesanan', 'Panjang lembar mengikuti kebutuhan atap.'],
                ['cloud', 'Tahan karat', 'Cocok untuk atap gudang, kanopi, dan dinding.'],
            ],
            'Aksesoris' => [
                ['check-circle', 'Pas dengan rangka', 'Dipilih untuk profil baja ringan yang kami jual.'],
                ['truck', 'Satu kali pesan', 'Lengkapi kebutuhan proyek dalam satu pengiriman.'],
            ],
            'Plafon' => [
                ['check-circle', 'Rata & presisi', 'Profil lurus membuat permukaan plafon rapi tanpa bergelombang.'],
                ['shield', 'Anti rayap', 'Pengganti rangka kayu yang tidak lapuk dan tidak melengkung.'],
                ['wrench', 'Mudah dipasang', 'Ringan dan cukup disekrup ke papan gypsum atau GRC.'],
            ],
        ];

        Category::query()->doesntHave('highlights')->whereIn('name', array_keys($highlights))->each(
            function (Category $category) use ($highlights): void {
                foreach ($highlights[$category->name] as $position => [$icon, $title, $description]) {
                    $category->highlights()->create(compact('icon', 'title', 'description', 'position'));
                }
            },
        );
    }
}
