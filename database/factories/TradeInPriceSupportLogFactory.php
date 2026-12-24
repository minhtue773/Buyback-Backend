<?php

namespace Database\Factories;

use App\Models\TradeInOrder;
use App\Models\TradeInPriceSupportLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradeInPriceSupportLog>
 */
class TradeInPriceSupportLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => TradeInOrder::factory(),
            'supported_by' => User::factory(),
            'quoted_price' => 10000000,
            'supported_price' => 10200000,
            'support_note' => fake()->sentence(),
            'supported_at' => now(),
        ];
    }
}
