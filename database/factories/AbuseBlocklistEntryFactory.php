<?php

namespace Database\Factories;

use App\Enums\AbuseBlocklistReason;
use App\Enums\AbuseSignalKind;
use App\Models\AbuseBlocklistEntry;
use App\Services\AbuseBlocklistService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AbuseBlocklistEntry>
 */
class AbuseBlocklistEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => AbuseSignalKind::Email,
            'value_hash' => AbuseBlocklistService::hash(AbuseSignalKind::Email, fake()->unique()->safeEmail()),
            'reason' => AbuseBlocklistReason::Banned,
            'expires_at' => null,
        ];
    }

    public function deletedWithPurchase(): static
    {
        return $this->state(fn () => [
            'reason' => AbuseBlocklistReason::DeletedWithPurchase,
            'expires_at' => now()->addMonths(config('abuse-blocklist.retention_months')),
        ]);
    }
}
