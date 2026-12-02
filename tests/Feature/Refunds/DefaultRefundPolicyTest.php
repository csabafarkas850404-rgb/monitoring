<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\DefaultRefundPolicy;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class DefaultRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_the_unused_part_of_the_period(): void
    {
        $decision = (new DefaultRefundPolicy)->calculate($this->context(RefundReason::Goodwill));

        $this->assertTrue($decision->eligible);
        $this->assertSame(2000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::DefaultGoodwillProrata, $decision->ruleCode);
    }

    public function test_is_not_eligible_once_the_period_has_ended(): void
    {
        $decision = (new DefaultRefundPolicy)->calculate($this->context(RefundReason::Goodwill, [
            'now' => CarbonImmutable::parse('2026-02-05 00:00:00'),
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(0, $decision->amountMinor);
    }
}
