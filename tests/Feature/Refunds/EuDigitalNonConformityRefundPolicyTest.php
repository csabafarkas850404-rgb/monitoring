<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\EuDigitalNonConformityRefundPolicy;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class EuDigitalNonConformityRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_the_part_of_the_period_since_the_service_became_faulty(): void
    {
        $decision = (new EuDigitalNonConformityRefundPolicy)->calculate($this->context(RefundReason::DigitalServiceNonConformity, [
            'nonConformingSinceAt' => CarbonImmutable::parse('2026-01-16 00:00:00'),
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(1500, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::EuDigitalNonConformity, $decision->ruleCode);
    }

    public function test_a_fault_from_before_the_period_refunds_the_whole_period(): void
    {
        $decision = (new EuDigitalNonConformityRefundPolicy)->calculate($this->context(RefundReason::DigitalServiceNonConformity, [
            'nonConformingSinceAt' => CarbonImmutable::parse('2025-12-20 00:00:00'),
        ]));

        $this->assertSame(3000, $decision->amountMinor);
    }

    public function test_is_not_eligible_without_the_date_of_the_fault(): void
    {
        $decision = (new EuDigitalNonConformityRefundPolicy)->calculate($this->context(RefundReason::DigitalServiceNonConformity));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }

    public function test_is_not_eligible_for_an_empty_period(): void
    {
        $decision = (new EuDigitalNonConformityRefundPolicy)->calculate($this->context(RefundReason::DigitalServiceNonConformity, [
            'periodEnd' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'nonConformingSinceAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }
}
