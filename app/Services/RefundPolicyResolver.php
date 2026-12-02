<?php

namespace App\Services;

use App\Contracts\RefundPolicy;
use App\Enums\RefundReason;
use App\Models\BillingAccount;
use App\Models\LegalCountry;
use App\Models\User;
use App\Services\RefundPolicies\DefaultRefundPolicy;
use App\Services\RefundPolicies\EuDigitalNonConformityRefundPolicy;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use App\Services\RefundPolicies\UsIllinoisRenewalErrorRefundPolicy;
use App\Services\RefundPolicies\UsMaineUnauthorizedRefundPolicy;
use App\Services\RefundPolicies\UsNewYorkPriceIncreaseRefundPolicy;

/**
 * Ország/állam + ok -> melyik RefundPolicy alkalmazandó. Az ország->régió
 * feloldást ÚJRAHASZNÁLJA a legal-compliance csomag már meglévő,
 * cache-elt LegalCountry::getRegionsForCountries()-ét (ugyanaz a
 * mechanizmus, mint amit a jogi dokumentumok országonkénti kiválasztása
 * használ) - NEM kell külön ország->régió táblát/configot bevezetni ehhez.
 *
 * US state-specifikus policy-khoz (Maine/New York/Illinois) $stateCode
 * kell - ennek forrása a számlázási cím állama (BillingAddressData::$state,
 * a BillingController US címnél gyűjti; a felhasználói refund és az admin
 * "Számítás" is ezt adja át). Állam nélkül (pl. hiányos számlázási cím) a
 * 3 policy nem illeszkedik, a DefaultRefundPolicy fut.
 */
final class RefundPolicyResolver
{
    public function resolve(?string $countryCode, ?string $stateCode, RefundReason $reason): RefundPolicy
    {
        $regionCode = $countryCode
            ? (LegalCountry::getRegionsForCountries()[$countryCode] ?? null)
            : null;

        return match (true) {
            $regionCode === 'EU' && $reason === RefundReason::StatutoryWithdrawal => app(EuWithdrawalRefundPolicy::class),

            $regionCode === 'EU' && $reason === RefundReason::DigitalServiceNonConformity => app(EuDigitalNonConformityRefundPolicy::class),

            $countryCode === 'US' && $stateCode === 'ME' && $reason === RefundReason::UnauthorizedRenewal => app(UsMaineUnauthorizedRefundPolicy::class),

            $countryCode === 'US' && $stateCode === 'NY' && $reason === RefundReason::UndisclosedPriceIncrease => app(UsNewYorkPriceIncreaseRefundPolicy::class),

            $countryCode === 'US' && $stateCode === 'IL' && $reason === RefundReason::UnauthorizedRenewal => app(UsIllinoisRenewalErrorRefundPolicy::class),

            default => app(DefaultRefundPolicy::class),
        };
    }

    /**
     * A user visszatérítésre irányadó joghatósága: a számlázási cím országa és
     * (US-nál) állama, cím hiányában a regisztrált ország. A számlázási cím a
     * pontosabb - a default_country_code csak a user választása/detektált
     * országa (lásd /admin/docs/refund-policy).
     *
     * @return array{0: string|null, 1: string|null} országkód, US állam
     */
    public function jurisdictionOf(User $user): array
    {
        return $this->jurisdictionFrom($user->billingAccount, $user->default_country_code);
    }

    /**
     * Mint jurisdictionOf(), egy számlázási fiókból kiindulva - az admin
     * visszatérítés egy számla fiókjából indul (AdminRefundController). A
     * számlázási fiók userenként egy, így az eredmény ugyanaz; törölt usernél
     * viszont a fiók usere (SoftDeletes) null - ilyenkor csak a számlázási cím
     * számít.
     *
     * @return array{0: string|null, 1: string|null} országkód, US állam
     */
    public function jurisdictionOfBillingAccount(BillingAccount $billingAccount): array
    {
        return $this->jurisdictionFrom($billingAccount, $billingAccount->user?->default_country_code);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function jurisdictionFrom(?BillingAccount $billingAccount, ?string $registeredCountryCode): array
    {
        $billingAddress = $billingAccount?->billing_address;

        return [$billingAddress?->countryCode ?? $registeredCountryCode, $billingAddress?->state];
    }
}
