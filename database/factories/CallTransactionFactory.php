<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CallTransaction>
 */
class CallTransactionFactory extends Factory
{
    public function definition(): array
    {
        $duration = fake()->numberBetween(15, 240);
        $revenue = round(($duration / 60) * 2.5, 4);
        $cost = round(($duration / 60) * 0.95, 4);

        return [
            'organization_id' => Organization::factory(),
            'agent_id' => Agent::factory(),
            'call_id' => 'CALL-' . strtoupper(Str::random(12)),
            'direction' => fake()->randomElement(['inbound', 'outbound']),
            'from_number' => '+91' . fake()->numerify('9#########'),
            'to_number' => '+91' . fake()->numerify('8#########'),
            'call_duration' => $duration,
            'cost' => $cost,
            'revenue' => $revenue,
            'profit' => round($revenue - $cost, 4),
            'status' => fake()->randomElement(['answered', 'declined', 'unanswered', 'failed']),
            'transaction_date' => fake()->dateTimeBetween('-6 months', 'now'),
        ];
    }
}
