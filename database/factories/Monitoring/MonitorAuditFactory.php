<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorAudit>
 */
class MonitorAuditFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'ran_at' => now(),
            'score' => fake()->numberBetween(60, 100),
            'summary' => null,
        ];
    }
}
