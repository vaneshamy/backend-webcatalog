<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Kategori produk baja ringan dan perlengkapan atap.
     */
    public function run(): void
    {
        $categories = [
            'Rangka Atap' => 'Profil kanal C baja ringan untuk kuda-kuda atap.',
            'Reng' => 'Reng baja ringan penopang penutup atap.',
            'Genteng Metal' => 'Genteng metal berpasir dan genteng metal pelapis warna.',
            'Spandek' => 'Atap dan dinding spandek berbagai ketebalan.',
            'Aksesoris' => 'Sekrup, bracket, dan perlengkapan pemasangan.',
            'Plafon' => 'Rangka plafon hollow dan aksesorisnya.',
        ];

        foreach ($categories as $name => $description) {
            Category::query()->updateOrCreate(['name' => $name], ['description' => $description]);
        }
    }
}
