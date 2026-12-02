<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Agent>
 */
class AgentFactory extends Factory
{
    public function definition(): array
    {
        $transferEnabled = fake()->boolean(35);

        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->randomElement(['Aria', 'Rohan', 'Nova', 'Kavya', 'Atlas', 'Mira', 'Veda', 'Zara']) . ' ' . fake()->randomElement(['Sales', 'Support', 'Concierge', 'Booking', 'Collections']) . ' AI',
            'phone_number' => '+91' . fake()->numerify('8#########'),
            'voice' => fake()->randomElement(['Aria (Neural)', 'Rohan (Neural)', 'Maya (Studio)', 'Liam (HD)', 'Ananya (Neural)']),
            'supported_languages' => fake()->randomElements(['en-US', 'en-IN', 'hi-IN', 'ta-IN', 'es-ES'], fake()->numberBetween(1, 3)),
            'direction' => fake()->randomElement(['inbound', 'outbound']),
            'call_type' => fake()->randomElement(['sip', 'web']),
            'status' => fake()->boolean(85) ? 'active' : 'inactive',
            'call_transfer_enabled' => $transferEnabled,
            'transfer_phone_number' => $transferEnabled ? '+91' . fake()->numerify('7#########') : null,
        ];
    }
}
