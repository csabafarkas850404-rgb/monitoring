<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorGroup>
 */
class MonitorGroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->company(),
        ];
    }
}
