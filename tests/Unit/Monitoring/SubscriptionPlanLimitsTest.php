<?php

namespace Tests\Unit\Monitoring;

use App\Enums\SubscriptionPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A csomagonkénti monitoring-korlátok táblázata (ROADMAP 4.1): ha valaki egy számot átír, a
 * teszt jelzi, hogy a csomag-leírásnak és a kommunikációnak is változnia kell.
 */
class SubscriptionPlanLimitsTest extends TestCase
{
    /**
     * @return array<string, array{SubscriptionPlan, int, int, int, int, int|null, int, list<string>}>
     */
    public static function limits(): array
    {
        return [
            'free' => [SubscriptionPlan::Free, 2, 300, 7, 0, 1, 7, ['email']],
            'standard' => [SubscriptionPlan::Standard, 10, 180, 1, 0, 1, 30, ['email', 'telegram', 'slack', 'discord']],
            'premium' => [SubscriptionPlan::Premium, 50, 60, 1, 50, 5, 90, ['email', 'telegram', 'slack', 'discord', 'webhook']],
            'platinum' => [SubscriptionPlan::Platinum, 150, 60, 1, 200, null, 365, ['email', 'telegram', 'slack', 'discord', 'webhook', 'sms']],
        ];
    }

    /**
     * @param  list<string>  $channels
     */
    #[DataProvider('limits')]
    public function test_each_plan_has_the_documented_limits(SubscriptionPlan $plan, int $monitors, int $interval, int $auditDays, int $sitemapPages, ?int $statusPages, int $retention, array $channels): void
    {
        $this->assertSame($monitors, $plan->monitorLimit());
        $this->assertSame($interval, $plan->minCheckIntervalSeconds());
        $this->assertSame($auditDays, $plan->auditIntervalDays());
        $this->assertSame($sitemapPages, $plan->auditSitemapPages());
        $this->assertSame($statusPages, $plan->statusPageLimit());
        $this->assertSame($retention, $plan->resultRetentionDays());
        $this->assertSame($channels, $plan->allowedAlertChannelTypes());
    }

    public function test_every_limit_grows_or_stays_with_the_tier(): void
    {
        $plans = SubscriptionPlan::cases();

        for ($i = 1; $i < count($plans); $i++) {
            $lower = $plans[$i - 1];
            $higher = $plans[$i];

            $this->assertGreaterThan($lower->monitorLimit(), $higher->monitorLimit());
            $this->assertLessThanOrEqual($lower->minCheckIntervalSeconds(), $higher->minCheckIntervalSeconds());
            $this->assertLessThanOrEqual($lower->auditIntervalDays(), $higher->auditIntervalDays());
            $this->assertGreaterThanOrEqual($lower->auditSitemapPages(), $higher->auditSitemapPages());
            $this->assertGreaterThan($lower->resultRetentionDays(), $higher->resultRetentionDays());
            $this->assertEmpty(array_diff($lower->allowedAlertChannelTypes(), $higher->allowedAlertChannelTypes()));
            $this->assertTrue($higher->statusPageLimit() === null || $higher->statusPageLimit() >= $lower->statusPageLimit());
        }
    }
}
