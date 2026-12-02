<?php

namespace App\Enums;

/**
 * Miért kér a user/support visszatérítést - ettől függ, MELYIK policy
 * alkalmazható, nem csak az ország/állam (lásd RefundPolicyResolver).
 * Forrás: subscription_refund_consumer_law_EU_US_2026.md 7.2. szakasz.
 */
enum RefundReason: string
{
    case StatutoryWithdrawal = 'statutory_withdrawal';
    case DigitalServiceNonConformity = 'digital_service_non_conformity';
    case ServiceNotSupplied = 'service_not_supplied';
    case UnauthorizedRenewal = 'unauthorized_renewal';
    case UndisclosedPriceIncrease = 'undisclosed_price_increase';
    case DuplicateCharge = 'duplicate_charge';
    case Support = 'support';
    case Goodwill = 'goodwill';
}
