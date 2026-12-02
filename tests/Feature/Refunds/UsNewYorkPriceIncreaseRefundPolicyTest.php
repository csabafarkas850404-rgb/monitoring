<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\UsNewYorkPriceIncreaseRefundPolicy;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class UsNewYorkPriceIncreaseRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_the_unused_part_within_fourteen_days_of_the_increased_charge(): void
    {
        $decision = (new UsNewYorkPriceIncreaseRefundPolicy)->calculate($this->context(RefundReason::UndisclosedPriceIncrease, [
            'priceIncreaseChargedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(2000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::UsNyPriceIncreaseProrata, $decision->ruleCode);
    }

    public function test_is_not_eligible_more_than_fourteen_days_after_the_increased_charge(): void
    {
        $decision = (new UsNewYorkPriceIncreaseRefundPolicy)->calculate($this->context(RefundReason::UndisclosedPriceIncrease, [
            'priceIncreaseChargedAt' => CarbonImmutable::parse('2025-12-27 23:59:59'),
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }

    public function test_is_not_eligible_without_the_date_of_the_increased_charge(): void
    {
        $decision = (new UsNewYorkPriceIncreaseRefundPolicy)->calculate($this->context(RefundReason::UndisclosedPriceIncrease));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }
}
