<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class EuWithdrawalRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_the_full_amount_without_an_immediate_performance_acknowledgment(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-11 00:00:00'),
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(3000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $decision->ruleCode);
    }

    public function test_refunds_only_the_unused_part_after_an_immediate_performance_acknowledgment(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-11 00:00:00'),
            'immediatePerformanceAcknowledged' => true,
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(2000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $decision->ruleCode);
    }

    public function test_a_repeat_customer_without_an_acknowledgment_gets_the_prorated_proposal(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-11 00:00:00'),
            'repeatPurchaseDetected' => true,
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(2000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::EuWithdrawalRepeatProrata, $decision->ruleCode);
    }

    public function test_a_repeat_customer_with_an_acknowledgment_keeps_the_regular_prorata_rule(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-11 00:00:00'),
            'immediatePerformanceAcknowledged' => true,
            'repeatPurchaseDetected' => true,
        ]));

        $this->assertSame(2000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $decision->ruleCode);
    }

    public function test_a_repeat_customer_after_the_deadline_is_still_not_eligible(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-20 00:00:00'),
            'repeatPurchaseDetected' => true,
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }

    public function test_a_request_on_the_fourteenth_day_is_still_within_the_withdrawal_period(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-15 00:00:00'),
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $decision->ruleCode);
    }

    public function test_is_not_eligible_after_the_fourteen_day_period(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal, [
            'contractStartedAt' => CarbonImmutable::parse('2026-01-01 00:00:00'),
            'withdrawalRequestedAt' => CarbonImmutable::parse('2026-01-15 00:00:01'),
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(0, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }

    public function test_is_not_eligible_without_the_contract_and_request_dates(): void
    {
        $decision = (new EuWithdrawalRefundPolicy)->calculate($this->context(RefundReason::StatutoryWithdrawal));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }
}
