<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'price' => fake()->numberBetween(5, 500) * 1000,
            'unit' => fake()->randomElement(['batang', 'lembar', 'pcs', 'dus']),
            'stock' => fake()->numberBetween(0, 500),
            'description' => fake()->sentence(),
            'status' => ProductStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => ProductStatus::Published]);
    }

    public function archived(): static
    {
        return $this->state(['status' => ProductStatus::Archived]);
    }
}
