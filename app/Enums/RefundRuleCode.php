<?php

namespace App\Enums;

/**
 * Audit/support/jogi felülvizsgálat számára rögzíti, PONTOSAN melyik
 * szabály alapján számolódott egy RefundDecision - lásd
 * subscription_refund_consumer_law_EU_US_2026.md 7.3. szakasz.
 */
enum RefundRuleCode: string
{
    case DefaultGoodwillProrata = 'DEFAULT_GOODWILL_PRORATA';
    case EuWithdrawal14d = 'EU_WITHDRAWAL_14D';
    case EuWithdrawalRepeatProrata = 'EU_WITHDRAWAL_REPEAT_PRORATA';
    case EuDigitalNonConformity = 'EU_DIGITAL_NONCONFORMITY';
    case UsMeUnauthorized3x = 'US_ME_UNAUTHORIZED_3X';
    case UsNyPriceIncreaseProrata = 'US_NY_PRICE_INCREASE_PRORATA';
    case UsIlRenewalErrorFullCredit = 'US_IL_RENEWAL_ERROR_FULL_CREDIT';
    case NotEligible = 'NOT_ELIGIBLE';

    /**
     * Admin által, tetszőleges összegben, emberi mérlegeléssel elindított
     * visszatérítés (AdminRefundController) - SZÁNDÉKOSAN nem megy át
     * egyik RefundPolicy::calculate()-en sem, ezért nincs "kiszámolt"
     * rule code-ja - ez a marker jelzi az audit logban, hogy itt az
     * összeget ember adta meg, nem képlet.
     */
    case AdminDiscretionary = 'ADMIN_DISCRETIONARY';
}
