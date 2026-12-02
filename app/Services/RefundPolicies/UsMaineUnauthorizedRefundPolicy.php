<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * Maine, 10 M.R.S. §1210-D: jogosulatlan előfizetés/tagsági díj/egyéb
 * terhelés esetén a terhelt összeg HÁROMSZOROSA jár vissza (a törvény
 * "hibából eredő" kivétele - teljes refund az érintett terhelésekre -
 * itt szándékosan nincs implementálva, mert ez védekezés, nem
 * automatikusan alkalmazandó szabály; lásd
 * subscription_refund_consumer_law_EU_US_2026.md 5.1 szakasz).
 *
 * Csak RefundReason::UnauthorizedRenewal + stateCode === 'ME' esetén
 * releváns (lásd RefundPolicyResolver).
 */
final class UsMaineUnauthorizedRefundPolicy implements RefundPolicy
{
    public function calculate(RefundContext $context): RefundDecision
    {
        $unauthorizedAmount = $context->unauthorizedAmountMinor ?? $context->paidAmountMinor;

        if ($unauthorizedAmount <= 0) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.us_me_missing_amount'),
            );
        }

        return new RefundDecision(
            eligible: true,
            amountMinor: $unauthorizedAmount * 3,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::UsMeUnauthorized3x,
            explanation: __('admin.refunds.policy_explanations.us_me_unauthorized_3x'),
        );
    }
}
