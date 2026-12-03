<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->firstName() . ' Agent',
            'phone_number' => '+1' . fake()->numerify('##########'),
            'voice' => fake()->randomElement(['en-US-female-1', 'en-US-male-1', 'en-GB-female-1', 'hi-IN-female-1']),
            'languages' => fake()->randomElements(['en', 'hi', 'es', 'fr'], fake()->numberBetween(1, 2)),
            'direction' => fake()->randomElement(['outbound', 'inbound']),
            'call_type' => fake()->randomElement(['web', 'sip']),
            'status' => fake()->randomElement(['active', 'active', 'active', 'inactive']),
            'transfer_enabled' => fake()->boolean(40),
            'transfer_number' => '+1' . fake()->numerify('##########'),
        ];
    }
}
