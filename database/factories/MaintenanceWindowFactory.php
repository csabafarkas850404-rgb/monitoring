<?php

namespace Database\Factories;

use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceWindow>
 */
class MaintenanceWindowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'monitor_id' => null,
            'title' => fake()->words(3, true),
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
        ];
    }

    /**
     * Egy monitorra szóló ablak (a tulajdonosa a monitor tulajdonosa).
     */
    public function forMonitor(Monitor $monitor): static
    {
        return $this->state(fn (): array => ['user_id' => $monitor->user_id, 'monitor_id' => $monitor->id]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (): array => ['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(3)]);
    }

    public function past(): static
    {
        return $this->state(fn (): array => ['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
    }
}
