<?php

namespace App\DTOs;

use App\Enums\RefundReason;
use Carbon\CarbonInterface;

/**
 * Egy konkrét refund-kérés összes bemenete, amiből egy RefundPolicy
 * kiszámolja a RefundDecision-t. Szándékosan "kövér" DTO - egyetlen policy
 * sem használja az összes mezőt, de a resolver nem tudja előre, MELYIK
 * policy fut le, ezért minden policy-nak minden releváns adatot át kell
 * tudni adni (lásd subscription_refund_consumer_law_EU_US_2026.md
 * 7-8. szakasz: az ok, nem csak az ország, dönti el a szabályt).
 *
 * countryCode/stateCode: a user BILLING-joghatósága (pl. User::
 * default_country_code), NEM a jelenlegi request országa (LegalComplianceService::
 * getRequestCountry() erre nem jó, az a látogatás helye, nem a szerződésé).
 * stateCode: a számlázási cím US állama (BillingAddressData::$state) -
 * null esetén az US_ME/US_NY/US_IL policy-k nem illeszkednek (lásd
 * RefundPolicyResolver docblock).
 */
final class RefundContext
{
    public function __construct(
        public readonly RefundReason $reason,
        public readonly int $paidAmountMinor,
        public readonly string $currency,
        public readonly CarbonInterface $periodStart,
        public readonly CarbonInterface $periodEnd,
        public readonly CarbonInterface $now,
        public readonly ?string $countryCode = null,
        public readonly ?string $stateCode = null,
        /**
         * A jelen ELŐFIZETÉS eredeti megkötésének időpontja (nem a jelenlegi
         * billing period kezdete) - a 14 napos elállási jog ehhez képest
         * fut le, nem minden megújuláshoz képest újra.
         */
        public readonly ?CarbonInterface $contractStartedAt = null,
        public readonly ?CarbonInterface $withdrawalRequestedAt = null,
        /**
         * A user a checkoutnál kifejezetten kérte és tudomásul vette az
         * azonnali teljesítést (és ezzel az elállási jog korlátozódását) -
         * ennek bizonyítékát a checkoutnál a fizetési rekord őrzi (lásd PaymentController::immediatePerformanceAttributes()).
         * Enélkül a defaultunk a usernek kedvező (teljes refund).
         */
        public readonly bool $immediatePerformanceAcknowledged = false,
        /**
         * Mióta nem-konform (hibás) a szolgáltatás - EuDigitalNonConformityRefundPolicy-hoz.
         */
        public readonly ?CarbonInterface $nonConformingSinceAt = null,
        /**
         * A konkrét jogosulatlan terhelés összege - ha eltér a teljes
         * paidAmountMinor-tól (pl. csak egy adott hónap volt jogosulatlan).
         */
        public readonly ?int $unauthorizedAmountMinor = null,
        /**
         * Mikor terhelték meg az áremelt összeget - US_NY_PRICE_INCREASE_PRORATA-hoz.
         */
        public readonly ?CarbonInterface $priceIncreaseChargedAt = null,
        /**
         * A userhez (e-mail/kártya) a megőrzési időn belül egy korábbi,
         * vásárlással rendelkező, törölt fiók tartozik (lásd AbuseSignalService::
         * repeatPurchaseSignalKinds()) - EuWithdrawalRefundPolicy: ismételt
         * elállásnál az "azonnali teljesítés" elfogadás hiányában is az arányos
         * részt javasolja (a teljes összeg helyett).
         */
        public readonly bool $repeatPurchaseDetected = false,
    ) {}

    /**
     * A hátralévő (fel nem használt) előfizetési időszak arányos része
     * paidAmountMinor-ból, kerekítve - ugyanaz a képlet, amit
     * App\Services\RefundPolicies\DefaultRefundPolicy,
     * EuWithdrawalRefundPolicy és UsNewYorkPriceIncreaseRefundPolicy is
     * használ (mindhárom "arányos visszatérítés" jellegű policy).
     */
    public function remainingProratedAmountMinor(): int
    {
        $totalSeconds = $this->periodStart->diffInSeconds($this->periodEnd);
        $remainingSeconds = $this->now->lt($this->periodEnd)
            ? $this->now->diffInSeconds($this->periodEnd)
            : 0;
        $remainingFraction = $totalSeconds > 0 ? $remainingSeconds / $totalSeconds : 0;

        return (int) round($this->paidAmountMinor * $remainingFraction);
    }
}
