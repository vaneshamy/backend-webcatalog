<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Tanpa WithoutModelEvents: slug kategori & produk diisi oleh event `saving` di model.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            CategorySeeder::class,
            CategoryHighlightSeeder::class,
            ProductSeeder::class,
            ProductImageSeeder::class,
            ProductSpecSeeder::class,
            ProductVariantSeeder::class,
        ]);
    }
}
