<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\CategoryHighlight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategoryHighlight>
 */
class CategoryHighlightFactory extends Factory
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
            'icon' => fake()->randomElement(CategoryHighlight::ICONS),
            'title' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'position' => 0,
        ];
    }
}
