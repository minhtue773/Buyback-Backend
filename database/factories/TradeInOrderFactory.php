<?php

namespace Database\Factories;

use App\Models\TradeInOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradeInOrder>
 */
class TradeInOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_code' => 'MTB-'.fake()->unique()->bothify('##########'),
            'created_by' => User::factory(),
            'assigned_to' => User::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->numerify('##########'),
            'pkd_device_id' => fake()->numerify('DEVICE-#####'),
            'pkd_variant_id' => fake()->numerify('VARIANT-#####'),
            'device_name' => fake()->words(3, true),
            'variant_name' => fake()->words(2, true),
            'storage' => '256GB',
            'color' => fake()->colorName(),
            'device_snapshot' => ['device' => 'Test Phone', 'variant' => '256GB'],
            'quoted_price' => 10000000,
            'quote_snapshot' => ['source' => 'pkd', 'price' => 10000000],
            'quoted_at' => now(),
            'status' => 'pending',
        ];
    }
}
