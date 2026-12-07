<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorCheckResult>
 */
class MonitorCheckResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'checked_at' => now(),
            'is_up' => true,
            'status_code' => 200,
            'response_time_ms' => fake()->numberBetween(40, 900),
            'error' => null,
            'region' => null,
        ];
    }

    public function failed(string $error = 'Connection timed out'): static
    {
        return $this->state(fn (): array => [
            'is_up' => false,
            'status_code' => null,
            'response_time_ms' => null,
            'error' => $error,
        ]);
    }
}
