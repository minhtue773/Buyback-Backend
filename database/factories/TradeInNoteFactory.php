<?php

namespace Database\Factories;

use App\Models\TradeInNote;
use App\Models\TradeInOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradeInNote>
 */
class TradeInNoteFactory extends Factory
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
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
