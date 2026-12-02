<?php

namespace Tests\Feature\Refunds;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Services\RefundPolicies\UsIllinoisRenewalErrorRefundPolicy;
use Tests\TestCase;

class UsIllinoisRenewalErrorRefundPolicyTest extends TestCase
{
    use RefundScenario;

    public function test_refunds_the_full_paid_amount(): void
    {
        $decision = (new UsIllinoisRenewalErrorRefundPolicy)->calculate($this->context(RefundReason::UnauthorizedRenewal));

        $this->assertTrue($decision->eligible);
        $this->assertSame(3000, $decision->amountMinor);
        $this->assertSame(RefundRuleCode::UsIlRenewalErrorFullCredit, $decision->ruleCode);
    }

    public function test_is_not_eligible_without_a_paid_amount(): void
    {
        $decision = (new UsIllinoisRenewalErrorRefundPolicy)->calculate($this->context(RefundReason::UnauthorizedRenewal, [
            'paidAmountMinor' => 0,
        ]));

        $this->assertFalse($decision->eligible);
    }
}
