<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\UsMaineUnauthorizedRefundPolicy;
use Tests\TestCase;

class UsMaineUnauthorizedRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_three_times_the_unauthorized_charge(): void
    {
        $decision = (new UsMaineUnauthorizedRefundPolicy)->calculate($this->context(RefundReason::UnauthorizedRenewal, [
            'unauthorizedAmountMinor' => 1000,
        ]));

        $this->assertTrue($decision->eligible);
        $this->assertSame(3000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::UsMeUnauthorized3x, $decision->ruleCode);
    }

    public function test_falls_back_to_three_times_the_paid_amount_without_a_separate_unauthorized_amount(): void
    {
        $decision = (new UsMaineUnauthorizedRefundPolicy)->calculate($this->context(RefundReason::UnauthorizedRenewal));

        $this->assertSame(9000, $decision->amountMinor);
    }

    public function test_is_not_eligible_without_any_charged_amount(): void
    {
        $decision = (new UsMaineUnauthorizedRefundPolicy)->calculate($this->context(RefundReason::UnauthorizedRenewal, [
            'paidAmountMinor' => 0,
        ]));

        $this->assertFalse($decision->eligible);
        $this->assertSame(RefundRuleCode::NotEligible, $decision->ruleCode);
    }
}
