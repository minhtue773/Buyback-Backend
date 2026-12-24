<?php

namespace Database\Factories;

use App\Models\TradeInOrder;
use App\Models\TradeInStatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradeInStatusLog>
 */
class TradeInStatusLogFactory extends Factory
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
            'actor_id' => User::factory(),
            'from_status' => null,
            'to_status' => 'pending',
            'metadata' => [],
        ];
    }
}
