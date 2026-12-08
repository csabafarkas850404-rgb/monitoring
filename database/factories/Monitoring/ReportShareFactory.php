<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\ReportShare;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReportShare>
 */
class ReportShareFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token_hash' => ReportShare::hashToken(Str::random(40)),
        ];
    }
}
