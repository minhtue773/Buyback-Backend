<?php

namespace Database\Factories;

use App\Models\TelegramCallbackLog;
use App\Models\TradeInOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramCallbackLog>
 */
class TelegramCallbackLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'callback_query_id' => fake()->unique()->uuid(),
            'telegram_user_id' => fake()->numberBetween(100000000, 999999999999),
            'chat_id' => '-100'.fake()->numerify('##########'),
            'message_id' => fake()->numberBetween(1, 999999999),
            'order_id' => TradeInOrder::factory(),
            'action' => 'support_price',
            'status' => 'received',
        ];
    }
}
