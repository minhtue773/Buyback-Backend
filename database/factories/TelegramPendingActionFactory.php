<?php

namespace Database\Factories;

use App\Models\TelegramPendingAction;
use App\Models\TradeInOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramPendingAction>
 */
class TelegramPendingActionFactory extends Factory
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
            'telegram_user_id' => fake()->unique()->numberBetween(100000000, 999999999999),
            'chat_id' => '-100'.fake()->numerify('##########'),
            'prompt_message_id' => fake()->unique()->numberBetween(1, 999999999),
            'action' => 'support_price',
            'expires_at' => now()->addMinutes(15),
        ];
    }
}
