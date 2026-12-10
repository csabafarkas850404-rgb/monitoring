<?php

namespace Database\Factories;

use App\Models\Monitor;
use App\Models\MonitorIncident;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorIncident>
 */
class MonitorIncidentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'started_at' => now()->subMinutes(10),
            'resolved_at' => null,
            'cause' => 'connection_failed',
            'last_error' => 'Connection timed out',
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => ['resolved_at' => now()]);
    }
}
