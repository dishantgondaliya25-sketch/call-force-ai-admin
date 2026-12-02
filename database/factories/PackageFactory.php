<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Package>
 */
class PackageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'price' => fake()->randomElement([999, 2499, 4999]),
            'currency' => 'INR',
            'credits' => fake()->randomElement([1000, 3000, 7000]),
            'status' => 'active',
        ];
    }
}
