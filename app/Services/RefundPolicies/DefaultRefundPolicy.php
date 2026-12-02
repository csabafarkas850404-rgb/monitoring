<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * Önkéntes/goodwill visszatérítés: a hátralévő (fel nem használt) időszak
 * arányos része. Ez NEM jogi kötelezettség egyik országban sem a doksi
 * szerint (subscription_refund_consumer_law_EU_US_2026.md 1. és 11.
 * szakasz), hanem a cég saját, egységes policy-ja - ugyanaz a képlet, mint
 * a VoluntaryRefundService::refundCurrentPeriod() önkéntes
 * visszatérítésénél (korábban a SubscriptionController-ben inline volt).
 *
 * A resolver ide esik vissza minden olyan eset alatt, amihez nincs
 * statutory policy (lásd RefundPolicyResolver).
 */
final class DefaultRefundPolicy implements RefundPolicy
{
    public function calculate(RefundContext $context): RefundDecision
    {
        $amount = $context->remainingProratedAmountMinor();

        return new RefundDecision(
            eligible: $amount > 0,
            amountMinor: $amount,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::DefaultGoodwillProrata,
            explanation: __('admin.refunds.policy_explanations.default_prorata'),
        );
    }
}
