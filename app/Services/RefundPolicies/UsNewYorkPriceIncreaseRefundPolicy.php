<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * New York, GBL §527-a: ha az áremelt automatikus megújulási terhelést
 * friss (a magasabb árra vonatkozó) hozzájárulás nélkül hajtották végre,
 * a usernek legalább 14 napig lehetőséget kell adni a lemondásra, és a
 * hátralévő időszak ARÁNYOSAN jár vissza - lásd
 * subscription_refund_consumer_law_EU_US_2026.md 5.1 szakasz.
 *
 * Csak RefundReason::UndisclosedPriceIncrease + stateCode === 'NY'
 * esetén releváns (lásd RefundPolicyResolver).
 */
final class UsNewYorkPriceIncreaseRefundPolicy implements RefundPolicy
{
    private const CANCELLATION_WINDOW_DAYS = 14;

    public function calculate(RefundContext $context): RefundDecision
    {
        if (! $context->priceIncreaseChargedAt) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.us_ny_missing_charge_date'),
            );
        }

        $deadline = $context->priceIncreaseChargedAt->copy()->addDays(self::CANCELLATION_WINDOW_DAYS);

        if ($context->now->gt($deadline)) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.us_ny_deadline_expired'),
            );
        }

        $amount = $context->remainingProratedAmountMinor();

        return new RefundDecision(
            eligible: $amount > 0,
            amountMinor: $amount,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::UsNyPriceIncreaseProrata,
            explanation: __('admin.refunds.policy_explanations.us_ny_prorata'),
        );
    }
}
