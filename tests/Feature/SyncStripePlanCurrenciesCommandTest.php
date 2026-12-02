<?php

namespace Tests\Feature;

use App\Enums\SubscriptionPlan;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Stripe\Collection as StripeCollection;
use Stripe\Price;
use Stripe\Product;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Egyetlen csomag (Meccs-csomag / Standard, 8000 HUF) és rögzített árfolyam
 * (1 HUF = 0,0025 EUR = 0,003 USD), így a várt összegek kézzel ellenőrizhetők:
 * 8000 * 0,0025 = 20,00 EUR, 8000 * 0,003 = 24,00 USD.
 */
class SyncStripePlanCurrenciesCommandTest extends TestCase
{
    private const RATES_URL = 'https://rates.test/latest';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cashier.secret' => 'sk_test_sync',
            'services.stripe.plans.standard' => null,
            'stripe-products.exchange_rate_api_url' => self::RATES_URL,
            'stripe-products.target_currencies' => ['EUR', 'USD'],
            'stripe-products.ladders' => [
                'match' => [
                    'plan_class' => SubscriptionPlan::class,
                    'product_name_prefix' => 'Meccs-csomag',
                    'env_prefix' => 'STRIPE_PRICE_',
                    'tiers' => ['standard' => ['amount_huf' => 8000, 'amounts' => []]],
                ],
            ],
        ]);
    }

    public function test_fails_without_a_stripe_secret(): void
    {
        config(['cashier.secret' => null]);
        Http::fake();
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --force')->assertFailed();

        Http::assertNothingSent();
        $stripe->prices->shouldNotHaveReceived('all');
    }

    public function test_fails_when_the_exchange_rate_service_returns_an_error(): void
    {
        Http::fake([self::RATES_URL.'*' => Http::response([], 500)]);
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --force')
            ->expectsOutputToContain('HTTP 500')
            ->assertFailed();

        $stripe->prices->shouldNotHaveReceived('all');
    }

    public function test_fails_when_a_target_currency_is_missing_from_the_rates(): void
    {
        Http::fake([self::RATES_URL.'*' => Http::response(['rates' => ['EUR' => 0.0025]])]);
        $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --force')
            ->expectsOutputToContain('USD')
            ->assertFailed();
    }

    public function test_creates_a_missing_product_and_price_with_the_converted_currency_options(): void
    {
        $this->fakeRates();
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --force')
            ->expectsOutputToContain('STRIPE_PRICE_STANDARD=price_new')
            ->assertSuccessful();

        $stripe->products->shouldHaveReceived('create')->once()->with(['name' => 'Meccs-csomag - Standard']);
        $stripe->prices->shouldHaveReceived('create')->once()->with([
            'product' => 'prod_new',
            'currency' => 'huf',
            'unit_amount' => 800000,
            'recurring' => ['interval' => 'month'],
            'currency_options' => ['eur' => ['unit_amount' => 2000], 'usd' => ['unit_amount' => 2400]],
        ]);
    }

    public function test_a_fixed_amount_from_the_config_wins_over_the_exchange_rate(): void
    {
        config(['stripe-products.ladders.match.tiers.standard.amounts' => ['EUR' => 29.90]]);
        $this->fakeRates();
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --force')->assertSuccessful();

        $stripe->prices->shouldHaveReceived('create')->once()->with(Mockery::on(
            fn (array $params): bool => $params['currency_options'] === ['eur' => ['unit_amount' => 2990], 'usd' => ['unit_amount' => 2400]]
        ));
    }

    public function test_adds_only_the_missing_currency_to_a_configured_price(): void
    {
        config(['services.stripe.plans.standard' => 'price_std']);
        $this->fakeRates();
        $stripe = $this->fakeStripe(configured: $this->price(['eur' => ['unit_amount' => 1900]]));

        $this->artisan('stripe:sync-plan-prices --force')->assertSuccessful();

        $stripe->prices->shouldHaveReceived('update')->once()->with('price_std', ['currency_options' => ['usd' => ['unit_amount' => 2400]]]);
        $stripe->prices->shouldNotHaveReceived('create');
    }

    public function test_refresh_recalculates_every_currency_of_a_configured_price(): void
    {
        config(['services.stripe.plans.standard' => 'price_std']);
        $this->fakeRates();
        $stripe = $this->fakeStripe(configured: $this->price(['eur' => ['unit_amount' => 1900], 'usd' => ['unit_amount' => 2100]]));

        $this->artisan('stripe:sync-plan-prices --force --refresh')->assertSuccessful();

        $stripe->prices->shouldHaveReceived('update')->once()->with('price_std', [
            'currency_options' => ['eur' => ['unit_amount' => 2000], 'usd' => ['unit_amount' => 2400]],
        ]);
    }

    public function test_does_nothing_when_every_currency_is_already_set(): void
    {
        config(['services.stripe.plans.standard' => 'price_std']);
        $this->fakeRates();
        $stripe = $this->fakeStripe(configured: $this->price(['eur' => ['unit_amount' => 1900], 'usd' => ['unit_amount' => 2100]]));

        $this->artisan('stripe:sync-plan-prices --force')
            ->expectsOutputToContain('nincs teendő')
            ->assertSuccessful();

        $stripe->prices->shouldNotHaveReceived('update');
        $stripe->prices->shouldNotHaveReceived('create');
    }

    public function test_reuses_an_existing_price_with_the_same_product_name_instead_of_creating_a_duplicate(): void
    {
        $this->fakeRates();
        $stripe = $this->fakeStripe(existing: [$this->price([], 'price_found')]);

        $this->artisan('stripe:sync-plan-prices --force')->assertSuccessful();

        $stripe->products->shouldNotHaveReceived('create');
        $stripe->prices->shouldHaveReceived('update')->once()->with('price_found', Mockery::any());
    }

    public function test_dry_run_calls_nothing_that_changes_stripe(): void
    {
        $this->fakeRates();
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices --dry-run')->assertSuccessful();

        $stripe->products->shouldNotHaveReceived('create');
        $stripe->prices->shouldNotHaveReceived('create');
    }

    public function test_declining_the_confirmation_calls_nothing_that_changes_stripe(): void
    {
        $this->fakeRates();
        $stripe = $this->fakeStripe();

        $this->artisan('stripe:sync-plan-prices')
            ->expectsConfirmation('Végrehajtsam a fenti változtatásokat a Stripe-on (élő API hívások, HUF alapú Price-oknál nem visszavonható létrehozás)?', 'no')
            ->assertSuccessful();

        $stripe->products->shouldNotHaveReceived('create');
        $stripe->prices->shouldNotHaveReceived('create');
    }

    private function fakeRates(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RATES_URL.'*' => Http::response(['rates' => ['EUR' => 0.0025, 'USD' => 0.003]])]);
    }

    /**
     * @param  array<string, array{unit_amount: int}>  $currencyOptions
     */
    private function price(array $currencyOptions, string $id = 'price_std'): Price
    {
        return Price::constructFrom([
            'id' => $id,
            'active' => true,
            'currency' => 'huf',
            'unit_amount' => 800000,
            'recurring' => ['interval' => 'month'],
            'currency_options' => ['huf' => ['unit_amount' => 800000]] + $currencyOptions,
            'product' => ['object' => 'product', 'id' => 'prod_std', 'name' => 'Meccs-csomag - Standard'],
        ]);
    }

    /**
     * @param  list<Price>  $existing  a Stripe fiókban már lévő árak (névegyezéshez)
     */
    private function fakeStripe(?Price $configured = null, array $existing = []): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);

        $stripe->prices = Mockery::spy();
        $stripe->prices->shouldReceive('all')->andReturn(StripeCollection::constructFrom([
            'object' => 'list', 'data' => $existing, 'has_more' => false,
        ]));
        if ($configured) {
            $stripe->prices->shouldReceive('retrieve')->andReturn($configured);
        }
        $stripe->prices->shouldReceive('create')->andReturn(Price::constructFrom(['id' => 'price_new']));
        $stripe->prices->shouldReceive('update')->andReturn(Price::constructFrom(['id' => 'price_std']));

        $stripe->products = Mockery::spy();
        $stripe->products->shouldReceive('create')->andReturn(Product::constructFrom(['id' => 'prod_new']));

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }
}
