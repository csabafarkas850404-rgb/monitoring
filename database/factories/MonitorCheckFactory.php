<?php

namespace Database\Factories;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorCheck>
 */
class MonitorCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'name' => fake()->unique()->words(2, true),
            'path' => '/health/'.fake()->unique()->slug(1),
            'token' => MonitorCheck::newToken(),
            'expected_status_min' => 200,
            'expected_status_max' => 299,
            'timeout_seconds' => 10,
            'status' => MonitorStatus::Pending,
            'consecutive_failures' => 0,
        ];
    }

    public function down(): static
    {
        return $this->state(fn (): array => [
            'status' => MonitorStatus::Down,
            'consecutive_failures' => 2,
            'failing_since' => now()->subMinutes(10),
            'last_checked_at' => now(),
            'last_error' => 'unexpected_status: 503',
        ]);
    }
}
