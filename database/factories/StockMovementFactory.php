<?php

namespace Database\Factories;

use App\Enums\StockMovementReason;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 50);

        return [
            'product_id' => Product::factory(),
            'user_id' => null,
            'quantity' => $quantity,
            'stock_after' => $quantity,
            'reason' => StockMovementReason::Restock,
            'note' => null,
        ];
    }
}
