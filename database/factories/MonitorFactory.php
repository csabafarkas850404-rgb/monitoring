<?php

namespace Database\Factories;

use App\Enums\MonitorStatus;
use App\Enums\MonitorType;
use App\Models\Monitor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Monitor>
 */
class MonitorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->domainName(),
            'type' => MonitorType::Http,
            'url' => 'https://'.fake()->unique()->domainName(),
            'method' => 'GET',
            'expected_status_min' => 200,
            'expected_status_max' => 399,
            'check_interval_seconds' => 300,
            'timeout_seconds' => 10,
            'is_paused' => false,
            'status' => MonitorStatus::Pending,
            'consecutive_failures' => 0,
        ];
    }

    /**
     * Nem mentett (make()) monitorhoz: nem hoz létre tulajdonos usert, így
     * adatbázis nélkül is használható az ellenőrzések tesztjeiben.
     */
    public function unowned(): static
    {
        return $this->state(fn (): array => ['user_id' => 0]);
    }

    public function up(): static
    {
        return $this->state(fn (): array => [
            'status' => MonitorStatus::Up,
            'last_checked_at' => now(),
            'next_check_at' => now()->addSeconds(300),
        ]);
    }

    public function down(): static
    {
        return $this->state(fn (): array => [
            'status' => MonitorStatus::Down,
            'consecutive_failures' => 2,
            'last_checked_at' => now(),
            'next_check_at' => now()->addSeconds(300),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => ['is_paused' => true]);
    }

    public function dueForCheck(): static
    {
        return $this->state(fn (): array => ['next_check_at' => now()->subMinute()]);
    }

    public function keyword(string $keyword): static
    {
        return $this->state(fn (): array => [
            'type' => MonitorType::Keyword,
            'keyword' => $keyword,
        ]);
    }

    public function tcpPort(int $port = 443): static
    {
        return $this->state(fn (): array => [
            'type' => MonitorType::TcpPort,
            'url' => null,
            'host' => fake()->unique()->domainName(),
            'port' => $port,
        ]);
    }

    /**
     * Heartbeat (cron) monitor: nincs cél-cím, a feladat jelez a titkos tokenen.
     */
    public function heartbeat(int $periodMinutes = 60, int $graceMinutes = 5): static
    {
        return $this->state(fn (): array => [
            'type' => MonitorType::Heartbeat,
            'url' => null,
            'heartbeat_token' => Monitor::newHeartbeatToken(),
            'heartbeat_period_minutes' => $periodMinutes,
            'heartbeat_grace_minutes' => $graceMinutes,
        ]);
    }
}
