<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertChannel>
 */
class AlertChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'type' => AlertChannelType::Email,
            'config' => ['address' => fake()->safeEmail()],
            'is_verified' => true,
        ];
    }

    /**
     * Nem mentett (make()) csatornához: nem hoz létre tulajdonos usert.
     */
    public function unowned(): static
    {
        return $this->state(fn (): array => ['user_id' => 0]);
    }

    public function slack(): static
    {
        return $this->state(fn (): array => [
            'type' => AlertChannelType::Slack,
            'config' => ['webhook_url' => 'https://hooks.slack.com/services/T000/B000/'.fake()->bothify('????????')],
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => ['is_verified' => false]);
    }
}
