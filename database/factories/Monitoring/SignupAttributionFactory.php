<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\SignupAttribution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SignupAttribution>
 */
class SignupAttributionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'source' => 'direct',
            'medium' => null,
            'campaign' => null,
            'referrer_host' => null,
            'landing_path' => '/',
        ];
    }
}
