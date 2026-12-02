<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization>
 */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name) . '-' . fake()->unique()->numerify('###'),
            'email' => fake()->unique()->companyEmail(),
            'phone_number' => '+91' . fake()->numerify('9#########'),
            'status' => fake()->boolean(84) ? 'active' : 'inactive',
            'sms_enabled' => fake()->boolean(60),
            'call_transfer_enabled' => fake()->boolean(45),
            'caller_memory_enabled' => fake()->boolean(50),
            'wallet_balance' => fake()->randomFloat(2, 200, 12000),
            'concurrency_limit' => fake()->numberBetween(3, 10),
        ];
    }
}
