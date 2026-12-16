<?php

namespace Database\Factories;

use App\Enums\ProductVariantType;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state: varian model tanpa foto.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'type' => ProductVariantType::Model,
            'name' => ucfirst(fake()->unique()->word()),
            'color_hex' => null,
            'product_image_id' => null,
            'position' => 0,
        ];
    }

    public function color(): static
    {
        return $this->state(fn () => [
            'type' => ProductVariantType::Color,
            'name' => ucfirst(fake()->unique()->safeColorName()),
            'color_hex' => strtoupper(fake()->hexColor()),
        ]);
    }
}
