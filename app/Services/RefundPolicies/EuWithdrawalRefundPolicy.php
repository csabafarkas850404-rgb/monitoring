<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * EU 14 napos elállási jog digitális szolgáltatásra (2011/83/EU 9., 13.,
 * 14. cikk - lásd subscription_refund_consumer_law_EU_US_2026.md 3.2 és
 * 3.3 szakasz). Csak RefundReason::StatutoryWithdrawal esetén releváns,
 * a resolver csak akkor irányít ide (lásd RefundPolicyResolver).
 *
 * Két eset:
 * - a user NEM kérte/fogadta el kifejezetten az azonnali teljesítést
 *   (immediatePerformanceAcknowledged = false) -> a trader nem
 *   hivatkozhat az "arányos levonás" kivételre, a teljes befizetett
 *   összeg jár vissza;
 * - a user kifejezetten kérte az azonnali teljesítést -> a már
 *   igénybe vett időszak arányos része levonható, ugyanaz a képlet, mint
 *   a DefaultRefundPolicy-nál (a hátralévő rész jár vissza).
 *
 * FONTOS: ez a doksi saját "important legal limitation" figyelmeztetése
 * szerint jogi kutatási referencia, nem jogi tanácsadás - az
 * immediatePerformanceAcknowledged forrását (a checkoutnál rögzített kérés a
 * fizetési rekordon, lásd PaymentController::immediatePerformanceAttributes())
 * és a 14 napos határidő pontos indulópontját ügyvéddel érdemes jóváhagyatni
 * éles indulás előtt.
 */
final class EuWithdrawalRefundPolicy implements RefundPolicy
{
    public const WITHDRAWAL_WINDOW_DAYS = 14;

    public function calculate(RefundContext $context): RefundDecision
    {
        if (! $context->contractStartedAt || ! $context->withdrawalRequestedAt) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.eu_withdrawal_missing_dates'),
            );
        }

        $deadline = $context->contractStartedAt->copy()->addDays(self::WITHDRAWAL_WINDOW_DAYS);

        if ($context->withdrawalRequestedAt->gt($deadline)) {
            return new RefundDecision(
                eligible: false,
                amountMinor: 0,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::NotEligible,
                explanation: __('admin.refunds.policy_explanations.eu_withdrawal_deadline_expired'),
            );
        }

        if (! $context->immediatePerformanceAcknowledged && $context->repeatPurchaseDetected) {
            // Ismételt vásárló (korábbi, vásárlással rendelkező, törölt fiók ugyanazzal az
            // e-mail-címmel/kártyával): a javaslat az arányos rész. Ez CSAK javaslat, az
            // admin a végső összeget egyedileg dönti el (lásd AdminRefundController).
            return new RefundDecision(
                eligible: true,
                amountMinor: $context->remainingProratedAmountMinor(),
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::EuWithdrawalRepeatProrata,
                explanation: __('admin.refunds.policy_explanations.eu_withdrawal_repeat_prorata'),
            );
        }

        if (! $context->immediatePerformanceAcknowledged) {
            return new RefundDecision(
                eligible: true,
                amountMinor: $context->paidAmountMinor,
                currency: $context->currency,
                reason: $context->reason,
                ruleCode: RefundRuleCode::EuWithdrawal14d,
                explanation: __('admin.refunds.policy_explanations.eu_withdrawal_no_acknowledgment'),
            );
        }

        $amount = $context->remainingProratedAmountMinor();

        return new RefundDecision(
            eligible: true,
            amountMinor: $amount,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::EuWithdrawal14d,
            explanation: __('admin.refunds.policy_explanations.eu_withdrawal_prorata'),
        );
    }
}
