<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'product_name' => fn (array $attributes) => Product::find($attributes['product_id'])?->name ?? fake()->words(3, true),
            'unit_price' => fn (array $attributes) => Product::find($attributes['product_id'])?->price ?? 50000,
            'unit' => fn (array $attributes) => Product::find($attributes['product_id'])?->unit ?? Product::DEFAULT_UNIT,
            'quantity' => fake()->numberBetween(1, 10),
        ];
    }
}
