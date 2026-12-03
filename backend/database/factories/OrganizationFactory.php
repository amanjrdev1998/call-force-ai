<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'email' => fake()->unique()->companyEmail(),
            'phone' => '+1' . fake()->numerify('##########'),
            'status' => fake()->randomElement(['active', 'active', 'active', 'inactive']),
            'has_sms' => fake()->boolean(60),
            'has_call_transfer' => fake()->boolean(45),
            'has_caller_memory' => fake()->boolean(35),
            'wallet_balance' => fake()->randomFloat(2, 0, 5000),
        ];
    }
}
