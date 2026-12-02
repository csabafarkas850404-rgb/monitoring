<?php

namespace Database\Factories;

use App\Enums\WithdrawalRequestStatus;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WithdrawalRequest>
 */
class WithdrawalRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'stripe_subscription_id' => 'sub_'.fake()->unique()->bothify('??????????'),
            'plan_label' => 'Standard',
            'contract_started_at' => now()->subDays(5),
            'requested_at' => now(),
            'period_start' => now()->subDays(5),
            'period_end' => now()->addDays(25),
            'status' => WithdrawalRequestStatus::Pending,
        ];
    }
}
