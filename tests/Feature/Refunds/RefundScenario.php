<?php

namespace Tests\Feature\Refunds;

use App\DTOs\RefundContext;
use App\Enums\RefundReason;
use Carbon\CarbonImmutable;

/**
 * Közös, rögzített refund-forgatókönyv a policy-tesztekhez: 3000 egység egy
 * 30 napos időszakra (2026-01-01 - 2026-01-31), a "most" 2026-01-11, tehát
 * a hátralévő arányos rész 20/30 * 3000 = 2000.
 */
trait RefundScenario
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function context(RefundReason $reason, array $overrides = []): RefundContext
    {
        return new RefundContext(...array_merge([
            'reason' => $reason,
            'paidAmountMinor' => 3000,
            'currency' => 'HUF',
            'periodStart' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'periodEnd' => CarbonImmutable::parse('2026-01-31 00:00:00'),
            'now' => CarbonImmutable::parse('2026-01-11 00:00:00'),
        ], $overrides));
    }
}
