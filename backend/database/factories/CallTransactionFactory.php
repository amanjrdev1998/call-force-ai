<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class CallTransactionFactory extends Factory
{
    public function definition(): array
    {
        $duration = fake()->numberBetween(20, 300);
        $cost = round($duration * 0.02, 2);
        $revenue = round($duration * 0.05, 2);

        return [
            'organization_id' => Organization::factory(),
            'agent_id' => Agent::factory(),
            'duration_seconds' => $duration,
            'cost' => $cost,
            'revenue' => $revenue,
            // profit is computed by the model `saving` hook (revenue - cost)
            'status' => fake()->randomElement(['ended', 'ended', 'ended', 'declined', 'unanswered', 'failed']),
            'called_at' => fake()->dateTimeBetween('-11 months', 'now'),
        ];
    }
}
