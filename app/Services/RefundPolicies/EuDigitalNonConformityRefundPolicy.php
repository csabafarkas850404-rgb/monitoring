<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * EU Digitális Tartalom Irányelv ((EU) 2019/770) nem-konform (hibás)
 * digitális szolgáltatás miatti felmondás - lásd
 * subscription_refund_consumer_law_EU_US_2026.md 3.2 ("EU-specific
 * refund formula") szakasz. Csak
 * RefundReason::DigitalServiceNonConformity esetén releváns.
 *
 * refund = a nem-konform időszakra eső arányos rész + a hátralévő
 *          (előre kifizetett, de már nem teljesítendő) időszak összege
 *
 * Ez a két tag egyetlen intervallumra egyszerűsödik: a hiba
 * kezdetétől (nonConformingSinceAt) a period végéig eső arányos rész -
 * lásd a lenti számítást és a hozzá tartozó kommentet.
 */
final class EuDigitalNonConformityRefundPolicy implements RefundPolicy
{
    public function calculate(RefundContext $context): RefundDecision
    {
        if (! $context->nonConformingSinceAt) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.eu_nonconformity_missing_date'),
            );
        }

        $totalSeconds = $context->periodStart->diffInSeconds($context->periodEnd);

        if ($totalSeconds <= 0) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.eu_nonconformity_invalid_period'),
            );
        }

        // A nem-konform időszak kezdete nem eshet a period kezdete elé -
        // csak a jelen (kifizetett) periódusra vonatkozó résszel számolunk.
        $nonConformingFrom = $context->nonConformingSinceAt->lt($context->periodStart)
            ? $context->periodStart
            : $context->nonConformingSinceAt;

        // A nem-konform időszaktól a period végéig eső rész =
        // (a hiba óta eltelt, már kifizetett, de hibásan teljesített idő)
        // + (a period hátralévő, előre kifizetett, de már nem teljesítendő
        //   ideje) - a kettő ugyanaz az egy intervallum: [nonConformingFrom, periodEnd].
        $refundableSeconds = $nonConformingFrom->diffInSeconds($context->periodEnd);
        $refundableFraction = $refundableSeconds / $totalSeconds;

        $amount = (int) round($context->paidAmountMinor * $refundableFraction);

        return new RefundDecision(
            eligible: $amount > 0,
            amountMinor: $amount,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::EuDigitalNonConformity,
            explanation: __('admin.refunds.policy_explanations.eu_nonconformity_prorata'),
        );
    }
}
