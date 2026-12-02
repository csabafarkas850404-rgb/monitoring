<?php

namespace App\Services\RefundPolicies;

use App\Contracts\RefundPolicy;
use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\RefundRuleCode;

/**
 * Illinois, 815 ILCS 601 (Automatic Contract Renewal Act): hibából eredő
 * megújulási megfelelőségi hiba esetén a megújulástól a felmondásig
 * terhelt teljes összeg jár vissza (jóhiszemű/hiba-védekezés) - lásd
 * subscription_refund_consumer_law_EU_US_2026.md 5.1 szakasz.
 *
 * Csak RefundReason::UnauthorizedRenewal + stateCode === 'IL' esetén
 * releváns (lásd RefundPolicyResolver). Feltételezi, hogy
 * paidAmountMinor pontosan a megújulás óta terhelt összeget tartalmazza.
 */
final class UsIllinoisRenewalErrorRefundPolicy implements RefundPolicy
{
    public function calculate(RefundContext $context): RefundDecision
    {
        return new RefundDecision(
            eligible: $context->paidAmountMinor > 0,
            amountMinor: $context->paidAmountMinor,
            currency: $context->currency,
            reason: $context->reason,
            ruleCode: RefundRuleCode::UsIlRenewalErrorFullCredit,
            explanation: __('admin.refunds.policy_explanations.us_il_full_credit'),
        );
    }
}
