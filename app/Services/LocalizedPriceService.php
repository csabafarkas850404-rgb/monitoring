<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

/**
 * A /payment (csomagválasztó) oldalon megjelenített ár lokalizálása - lásd
 * PaymentController::choose(). A user országát (X-Country-Code fejléc,
 * App\Services\LegalComplianceService::getRequestCountry()) egy pénznemre képezzük le
 * (config('pricing.currency_by_country')), majd a hozzá tartozó Stripe
 * Price OBJEKTUM saját currency_options mezőjéből olvassuk ki az adott
 * pénznemhez tartozó összeget - ez garantálja, hogy amit itt mutatunk,
 * PONTOSAN az, amit a Stripe Checkout (Adaptive Pricing bekapcsolva a
 * Price-on, lásd /admin/docs/todo) ugyanabból a Price-ból tényleg felszámol
 * majd - nincs egy második, kézzel karbantartott ár-forrás, ami elcsúszhatna
 * a Stripe-nál beállított tényleges ártól.
 */
class LocalizedPriceService
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    /**
     * @return string 3 betűs ISO pénznemkód, nagybetűvel (pl. "EUR").
     */
    public function currencyForCountry(?string $countryCode): string
    {
        $countryCode = strtoupper((string) $countryCode);

        return config("pricing.currency_by_country.{$countryCode}") ?? config('invoicing.currency');
    }

    /**
     * A user TÉNYLEGES pénzneme - elsősorban a számlázási címe
     * (BillingAccount::billing_address) országa alapján, mert ez a
     * jogilag/adózásilag irányadó cím (ugyanezt a mezőt tekinti
     * irányadónak a BillingoInvoiceProvider és a RefundPolicyResolver is
     * a saját joghatóság-döntéseiknél - lásd
     * RefundPolicyResolver::jurisdictionOf()). A látogató aktuális helyzete
     * (X-Country-Code fejléc, App\Services\LegalComplianceService::getRequestCountry())
     * csak akkor számít, ha MÉG nincs kitöltött számlázási cím (pl. a
     * /payment oldal böngészésekor, a checkout előtt) - így legalább egy
     * ésszerű pénznem látszik már a cím megadása előtt is.
     *
     * Ez a metódus adja az alapját a Laravel\Cashier\Billable::
     * preferredCurrency() App\Models\User-beli felülírásának (lásd ott) -
     * tehát UGYANEZ a logika dönti el ténylegesen, milyen pénznemben
     * terheli meg a Stripe az egyszeri fizetést (checkoutCharge()), nem
     * csak azt, milyen pénznemben MUTATJUK az árat itt.
     */
    public function currencyForUser(User $user): string
    {
        $countryCode = $user->billingAccount?->billing_address?->countryCode
            ?? $this->legalCompliance->getRequestCountry();

        return $this->currencyForCountry($countryCode);
    }

    public function localeForCurrency(string $currency): string
    {
        return config('pricing.locale_by_currency.'.strtoupper($currency)) ?? config('cashier.currency_locale');
    }

    /**
     * Megjelenítendő string egy Stripe-tól kapott, legkisebb-pénznemegységben
     * (HUF-nál fillérben, unit_amount = forint * 100) érkező összegből (pl.
     * localizedPrice() eredménye, vagy egy Payout/BalanceTransaction Stripe
     * API amount mezője) - lásd config('pricing.zero_decimal_currencies')
     * docblockja: a HUF-ot IS 100-zal osztjuk (a Stripe API-ban ez sem
     * "zero-decimal"), csak utána a config-ban felsorolt pénznemeknél
     * tizedesjegy nélkül, ezres tagolással jelenítjük meg, mert a
     * hétköznapi HUF-használatban nincs forgalomban fillér-érme.
     */
    public function formatAmount(int $amount, string $currency): string
    {
        $currency = strtoupper($currency);

        if (in_array($currency, config('pricing.zero_decimal_currencies', []), true)) {
            $locale = $this->localeForCurrency($currency);
            $separators = str_starts_with($locale, 'hu') ? [',', ' '] : ['.', ','];

            return number_format($amount / 100, 0, $separators[0], $separators[1]).' '.$currency;
        }

        return Cashier::formatAmount($amount, $currency, $this->localeForCurrency($currency));
    }

    /**
     * A Stripe Price adott pénznemhez tartozó összege, a legkisebb
     * pénznemegységben - napi cache-eléssel (az árak ritkán változnak, nem
     * indokolt minden oldalbetöltésnél Stripe API-hívást tenni). Csak a
     * SIKERES lekérdezést cache-eljük - ha a Stripe hívás elhasal (pl. a
     * Price ID törölve/hibás, vagy STRIPE_SECRET nincs beállítva), null-t
     * adunk vissza, cache-elés NÉLKÜL, hogy egy átmeneti hiba ne "fagyjon
     * bele" akár egy napra - a hívó (PaymentController) ilyenkor egyszerűen
     * nem mutat árat az adott csomagnál, ugyanúgy, mint eddig (lásd a
     * "csendes kikapcsolás" mintát a Turnstile-nál/Firebase-nél).
     *
     * @return array{amount: int, currency: string}|null
     */
    public function localizedPrice(string $stripePriceId, string $currency): ?array
    {
        return $this->localizedPrices([$stripePriceId], $currency)[$stripePriceId];
    }

    /**
     * Mint a localizedPrice(), több Price-ra egyszerre: a cache-t egyetlen
     * Cache::many() (Redis MGET) hívással olvassa (a /payment oldal 6
     * csomagja így 6 GET helyett egy), és csak a hiányzókat kéri le a
     * Stripe-tól.
     *
     * @param  list<string>  $stripePriceIds
     * @return array<string, array{amount: int, currency: string}|null> Price ID szerint
     */
    public function localizedPrices(array $stripePriceIds, string $currency): array
    {
        if (! filled(config('cashier.secret')) || $stripePriceIds === []) {
            return array_fill_keys($stripePriceIds, null);
        }

        $currency = strtolower($currency);
        $cacheKeys = [];

        foreach ($stripePriceIds as $stripePriceId) {
            $cacheKeys[$stripePriceId] = "stripe_price_localized:{$stripePriceId}:{$currency}";
        }

        $cached = Cache::many(array_values($cacheKeys));
        $prices = [];
        $fetched = [];

        foreach ($cacheKeys as $stripePriceId => $cacheKey) {
            $prices[$stripePriceId] = $cached[$cacheKey] ?? $this->fetchFromStripe($stripePriceId, $currency);

            if (! isset($cached[$cacheKey]) && $prices[$stripePriceId] !== null) {
                $fetched[$cacheKey] = $prices[$stripePriceId];
            }
        }

        // A frissen lekért árak egyetlen cache-írásban (nem áranként külön).
        if ($fetched !== []) {
            Cache::putMany($fetched, now()->addDay());
        }

        return $prices;
    }

    /**
     * A localizedPrice() napi cache-ét üríti egy adott Price MINDEN ismert
     * (config('pricing.currency_by_country')-ban szereplő) pénznemére -
     * akkor kell hívni, ha a Price currency_options mezője a szolgáltatáson
     * KÍVÜLRŐL változott (lásd App\Console\Commands\
     * SyncStripePlanCurrenciesCommand), különben a /payment oldal és a
     * checkout akár 1 napig a régi (pl. "nincs currency_option, HUF-ra
     * esünk vissza") cache-elt eredményt látná az újonnan beállított
     * currency_option ellenére.
     */
    public function forgetCachedPrice(string $stripePriceId): void
    {
        $currencies = array_unique(array_map(
            'strtolower',
            [...array_values(config('pricing.currency_by_country', [])), config('invoicing.currency')]
        ));

        foreach ($currencies as $currency) {
            Cache::forget("stripe_price_localized:{$stripePriceId}:{$currency}");
        }
    }

    /**
     * @return array{amount: int, currency: string}|null
     */
    private function fetchFromStripe(string $stripePriceId, string $currency): ?array
    {
        try {
            $price = Cashier::stripe()->prices->retrieve($stripePriceId, [
                'expand' => ['currency_options'],
            ]);
        } catch (ApiErrorException $e) {
            report($e);

            return null;
        }

        if ($currency === strtolower($price->currency)) {
            return ['amount' => $price->unit_amount, 'currency' => strtoupper($price->currency)];
        }

        $option = $price->currency_options[$currency] ?? null;

        if ($option) {
            return ['amount' => $option->unit_amount, 'currency' => strtoupper($currency)];
        }

        // A Price-on nincs beállítva currency_option ehhez a pénznemhez
        // (lásd config/pricing.php docblockja - ehhez a Stripe Dashboardon
        // kellene felvenni) - a Price saját alap pénznemére/összegére esünk
        // vissza, hogy legalább VALAMILYEN (konzisztens) ár látszódjon,
        // ahelyett hogy elrejtenénk az egész csomagot.
        Log::info('A Stripe Price-on nincs currency_option a kért pénznemhez - az alap pénznemre esünk vissza.', [
            'stripe_price_id' => $stripePriceId,
            'requested_currency' => $currency,
            'fallback_currency' => $price->currency,
        ]);

        return ['amount' => $price->unit_amount, 'currency' => strtoupper($price->currency)];
    }
}
