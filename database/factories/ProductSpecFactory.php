<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductSpec>
 */
class ProductSpecFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'label' => fake()->unique()->randomElement(['Ketebalan', 'Panjang', 'Lebar', 'Tinggi profil', 'Mutu baja', 'Lapisan']),
            'value' => fake()->randomFloat(2, 0.3, 1.2).' mm',
            'is_key' => false,
            'position' => 0,
        ];
    }

    /**
     * Spesifikasi kunci: tampil sebagai chip di kartu dan angka besar di detail produk.
     */
    public function key(): static
    {
        return $this->state(fn () => ['is_key' => true]);
    }
}
