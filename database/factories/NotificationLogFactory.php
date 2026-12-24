<?php

namespace Database\Factories;

use App\Models\NotificationLog;
use App\Models\TradeInOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationLog>
 */
class NotificationLogFactory extends Factory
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
            'channel' => 'telegram',
            'notification_type' => 'new_order',
            'chat_id' => '-100'.fake()->numerify('##########'),
            'payload' => ['text' => 'New trade-in order'],
            'status' => 'pending',
            'attempts' => 0,
            'idempotency_key' => fake()->unique()->uuid(),
        ];
    }
}
