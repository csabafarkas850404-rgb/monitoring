<?php

namespace Tests\Feature\Billing;

use App\DTOs\BillingAddressData;
use App\Models\BillingAccount;
use App\Models\User;
use App\Services\LocalizedPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Tests\TestCase;

class LocalizedPriceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_currency_for_country_maps_known_countries(): void
    {
        $service = app(LocalizedPriceService::class);

        $this->assertSame('HUF', $service->currencyForCountry('HU'));
        $this->assertSame('EUR', $service->currencyForCountry('DE'));
        $this->assertSame('USD', $service->currencyForCountry('US'));
        $this->assertSame('AUD', $service->currencyForCountry('AU'));
    }

    public function test_currency_for_country_is_case_insensitive(): void
    {
        $service = app(LocalizedPriceService::class);

        $this->assertSame('EUR', $service->currencyForCountry('de'));
    }

    public function test_currency_for_country_falls_back_to_the_invoicing_default_for_an_unknown_country(): void
    {
        config(['invoicing.currency' => 'HUF']);
        $service = app(LocalizedPriceService::class);

        $this->assertSame('HUF', $service->currencyForCountry('ZZ'));
        $this->assertSame('HUF', $service->currencyForCountry(null));
    }

    public function test_locale_for_currency_maps_known_currencies(): void
    {
        $service = app(LocalizedPriceService::class);

        $this->assertSame('hu_HU', $service->localeForCurrency('HUF'));
        $this->assertSame('de_DE', $service->localeForCurrency('EUR'));
        $this->assertSame('en_US', $service->localeForCurrency('USD'));
        $this->assertSame('en_AU', $service->localeForCurrency('AUD'));
    }

    public function test_locale_for_currency_falls_back_to_the_cashier_default_for_an_unknown_currency(): void
    {
        config(['cashier.currency_locale' => 'hu']);
        $service = app(LocalizedPriceService::class);

        $this->assertSame('hu', $service->localeForCurrency('GBP'));
    }

    /**
     * A Stripe API-ban a HUF IS a szokásos, 100-as szorzós ("fillér")
     * legkisebb egységet használja (699000 = 6990 Ft) - lásd
     * LocalizedPriceService::formatAmount() docblockja. A "zero decimal"
     * config csak azt jelenti, hogy a VÉGEREDMÉNYT tizedesjegy nélkül
     * jelenítjük meg, nem azt, hogy a bemenet már eleve egész forint.
     */
    public function test_format_amount_displays_huf_without_decimals_after_converting_from_the_stripe_minor_unit(): void
    {
        $service = app(LocalizedPriceService::class);

        $this->assertSame('6 990 HUF', $service->formatAmount(699_000, 'HUF'));
    }

    public function test_format_amount_uses_the_locale_aware_cashier_formatter_for_a_two_decimal_currency(): void
    {
        $service = app(LocalizedPriceService::class);

        // Nem szó szerinti string-literált hasonlítunk (az ICU de_DE
        // NBSP/narrow-no-break-space-et használ a szám és a € szimbólum
        // között, ami vizuálisan "sima" szóköznek tűnik, de más byte) -
        // hanem azt ellenőrizzük, hogy a Cashier saját formázójával
        // AZONOS eredményt ad (azaz tényleg delegál, nem a HUF-ágon fut át).
        $this->assertSame(
            Cashier::formatAmount(999, 'EUR', 'de_DE'),
            $service->formatAmount(999, 'EUR')
        );
    }

    /**
     * Amíg STRIPE_SECRET nincs beállítva (lokál/teszt), a localizedPrice()
     * NEM tesz valódi Stripe API hívást - egyszerűen null-t ad vissza,
     * hogy a /payment oldal ilyenkor csak ár nélkül jelenítse meg a
     * csomagot, ne hasaljon el.
     */
    public function test_localized_price_returns_null_without_a_configured_stripe_secret(): void
    {
        config(['cashier.secret' => null]);
        $service = app(LocalizedPriceService::class);

        $this->assertNull($service->localizedPrice('price_test_123', 'eur'));
    }

    public function test_localized_prices_returns_the_cached_prices_of_several_plans_keyed_by_price_id(): void
    {
        config(['cashier.secret' => 'sk_test_not_used']);
        Cache::put('stripe_price_localized:price_basic:eur', ['amount' => 990, 'currency' => 'EUR'], now()->addDay());
        Cache::put('stripe_price_localized:price_premium:eur', ['amount' => 1990, 'currency' => 'EUR'], now()->addDay());
        $service = app(LocalizedPriceService::class);

        $prices = $service->localizedPrices(['price_basic', 'price_premium'], 'EUR');

        $this->assertSame([
            'price_basic' => ['amount' => 990, 'currency' => 'EUR'],
            'price_premium' => ['amount' => 1990, 'currency' => 'EUR'],
        ], $prices);
    }

    public function test_currency_for_user_prefers_the_billing_address_country_over_the_request_header(): void
    {
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);
        $this->app->instance('request', Request::create('/', 'GET', server: ['HTTP_X_COUNTRY_CODE' => 'US']));

        $this->assertSame('EUR', app(LocalizedPriceService::class)->currencyForUser($user->fresh()));
    }

    public function test_currency_for_user_falls_back_to_the_request_header_without_a_billing_address(): void
    {
        $user = User::factory()->create();
        $this->app->instance('request', Request::create('/', 'GET', server: ['HTTP_X_COUNTRY_CODE' => 'US']));

        $this->assertSame('USD', app(LocalizedPriceService::class)->currencyForUser($user));
    }

    /**
     * Megbízható edge (Cloudflare) nélkül a kliens bármilyen országot
     * küldhetne a fejlécben - lásd config('legal-compliance.
     * trust_country_header').
     */
    public function test_currency_for_user_ignores_the_country_header_when_it_is_not_trusted(): void
    {
        config(['legal-compliance.trust_country_header' => false, 'legal-compliance.test_country_code' => 'HU']);
        $user = User::factory()->create();
        $this->app->instance('request', Request::create('/', 'GET', server: ['HTTP_X_COUNTRY_CODE' => 'US']));

        $this->assertSame('HUF', app(LocalizedPriceService::class)->currencyForUser($user));
    }

    public function test_currency_for_user_ignores_a_malformed_country_header(): void
    {
        config(['legal-compliance.trust_country_header' => true, 'legal-compliance.test_country_code' => 'HU']);
        $user = User::factory()->create();
        $this->app->instance('request', Request::create('/', 'GET', server: ['HTTP_X_COUNTRY_CODE' => 'US-NY']));

        $this->assertSame('HUF', app(LocalizedPriceService::class)->currencyForUser($user));
    }

    public function test_currency_for_user_falls_back_to_the_test_country_code_without_a_header_or_billing_address(): void
    {
        $user = User::factory()->create();
        config(['legal-compliance.test_country_code' => 'HU']);

        $this->assertSame('HUF', app(LocalizedPriceService::class)->currencyForUser($user));
    }

    /**
     * User::preferredCurrency() (a Laravel\Cashier\Billable alapértelmezett,
     * fix config('cashier.currency')-t visszaadó implementációjának
     * felülírása) ugyanezt a - számlázási cím szerinti - logikát kell
     * hogy kövesse, KISBETŰVEL (a Cashier/Stripe API ilyen alakban várja),
     * mert ez adja a checkoutCharge() tényleges Stripe-pénznemét.
     */
    public function test_user_preferred_currency_uses_the_billing_address_country_lowercased(): void
    {
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        $this->assertSame('eur', $user->fresh()->preferredCurrency());
    }

    /**
     * A SyncStripePlanCurrenciesCommand ezt hívja meg, miután Stripe-on
     * kívülről módosította egy Price currency_options mezőjét - enélkül a
     * localizedPrice() cache-elt ("nincs currency_option, HUF alapra
     * esünk vissza") eredménye akár 1 napig érvényben maradna az újonnan
     * beállított currency_option ellenére.
     */
    public function test_forget_cached_price_clears_every_known_currencys_cache_entry(): void
    {
        $service = app(LocalizedPriceService::class);
        $priceId = 'price_test_forget_cache';

        Cache::put("stripe_price_localized:{$priceId}:huf", ['amount' => 999000, 'currency' => 'HUF'], now()->addDay());
        Cache::put("stripe_price_localized:{$priceId}:eur", ['amount' => 999000, 'currency' => 'HUF'], now()->addDay());
        Cache::put("stripe_price_localized:{$priceId}:usd", ['amount' => 999000, 'currency' => 'HUF'], now()->addDay());

        $service->forgetCachedPrice($priceId);

        $this->assertNull(Cache::get("stripe_price_localized:{$priceId}:huf"));
        $this->assertNull(Cache::get("stripe_price_localized:{$priceId}:eur"));
        $this->assertNull(Cache::get("stripe_price_localized:{$priceId}:usd"));
    }
}
