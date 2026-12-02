<?php

namespace Tests\Feature;

use App\DTOs\BillingAddressData;
use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;
use App\Http\Controllers\PaymentController;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Notifications\ImmediatePerformanceConfirmationNotification;
use App\Services\PaymentRecordService;
use App\Support\OpenCheckoutSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Mockery\MockInterface;
use ReflectionMethod;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Collection as StripeCollection;
use Stripe\Exception\ApiConnectionException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;
use Tests\TestCase;

/**
 * Az ÚJ előfizetés/egyszeri vásárlás sikeres ága Stripe Checkout Session-t
 * indít (Cashier checkout()), ezért itt azt nem, csak a controllerben
 * ténylegesen tesztelhető ágakat fedjük le: a jogosultság-ellenőrzést (auth
 * middleware), a hiányzó price-id-s korai visszatérést, a choose/history/
 * success/cancel oldalakat, valamint a meglévő előfizetés csomagváltását -
 * utóbbit a containerből kért StripeClient dublőrével (lásd
 * fakeStripeSubscriptionSwap()).
 */
class PaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/payment')->assertRedirect(route('login'));
    }

    public function test_choose_page_renders_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertOk();
        $response->assertViewIs('payment.choose');
    }

    /**
     * A csomagár-lokalizáció (App\Services\LocalizedPriceService) az
     * X-Country-Code fejléc alapján dönt pénznemet, de a tényleges Stripe
     * API-hívás (STRIPE_SECRET hiányában, lásd .env) mindig null-t ad -
     * ez csak azt ellenőrzi, hogy egy külföldi országkód mellett is
     * hibátlanul renderel az oldal (ár nélkül), nem konkrét pénznemet.
     */
    public function test_choose_page_renders_with_a_foreign_country_header(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/payment');

        $response->assertOk();
        $response->assertViewHas('planPrices');
    }

    /**
     * Amíg nincs valós Stripe price beállítva (STRIPE_SECRET/price ID
     * hiányában, mint itt teszt közben), a csomagoknak SZÁNDÉKOSAN nem
     * szabad árat mutatniuk - nincs kódba égetett fallback-összeg (lásd
     * PaymentController::localizedPlanPrices() docblockja), hogy a
     * megjelenített ár mindig kizárólag a Stripe-on ténylegesen beállított
     * értékkel egyezzen.
     */
    public function test_choose_page_shows_no_price_for_event_invite_plans_without_a_configured_stripe_price(): void
    {
        // Explicit null-ra állítva, NEM a .env ambiens állapotára hagyatkozva
        // - ha valaki (fejlesztés közben, mint épp most) valódi Stripe price
        // ID-ket állít be a saját .env-jében, ez a teszt attól függetlenül is
        // megbízhatóan ugyanazt az ágat (nincs konfigurált price) fedje le.
        config([
            'services.stripe.event_invites_enabled' => true,
            'services.stripe.event_invite_plans.standard' => null,
            'services.stripe.event_invite_plans.premium' => null,
            'services.stripe.event_invite_plans.platinum' => null,
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertOk();
        $response->assertViewHas('eventInvitePlanPrices', function (Collection $prices) {
            return $prices[EventInvitePlan::Standard->value] === null
                && $prices[EventInvitePlan::Premium->value] === null
                && $prices[EventInvitePlan::Platinum->value] === null;
        });
    }

    /**
     * Az esemény-meghívó csomagok mögötti funkció még nincs kész, ezért
     * alapból kikapcsoltak (lásd config/services.php
     * stripe.event_invites_enabled): a kártya nem jelenik meg, és a
     * keret-számlálók Redis-olvasása sem fut le.
     */
    public function test_choose_page_hides_the_event_invite_plans_by_default(): void
    {
        $this->assertFalse(config('services.stripe.event_invites_enabled'));

        $response = $this->actingAs(User::factory()->create())->get('/payment');

        $response->assertOk();
        $response->assertDontSee(__('payment.event_invites.title'));
        $response->assertDontSee(route('payment.checkout.event-invite-subscription'));
        $response->assertViewHas('eventInvitesEnabled', false);
        $response->assertViewHas('eventInviteUsage', null);
        $response->assertSee(route('payment.checkout.subscription'));
    }

    public function test_choose_page_shows_the_event_invite_plans_when_enabled(): void
    {
        config(['services.stripe.event_invites_enabled' => true]);

        $response = $this->actingAs(User::factory()->create())->get('/payment');

        $response->assertOk();
        $response->assertSee(__('payment.event_invites.title'));
        $response->assertSee(route('payment.checkout.event-invite-subscription'));
        $response->assertViewHas('eventInvitesEnabled', true);
    }

    public function test_checkout_event_invite_subscription_returns_404_when_the_event_invites_are_disabled(): void
    {
        config([
            'services.stripe.event_invites_enabled' => false,
            'services.stripe.event_invite_plans.standard' => 'price_event_invite_standard_test',
        ]);

        $response = $this->actingAs(User::factory()->create())->post('/payment/event-invite-subscription', ['plan' => 'standard']);

        $response->assertNotFound();
        $response->assertSessionMissing('checkout_intent');
    }

    /**
     * A Free szint MINDKÉT csomag-létránál (SubscriptionPlan/EventInvitePlan)
     * megjelenik, első helyen (::cases() deklarációs sorrendje) - lásd
     * choose.blade.php.
     */
    public function test_choose_page_shows_the_free_plan_as_a_card(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertOk();
        $response->assertSeeInOrder(['Free', 'Standard', 'Premium', 'Platinum']);
    }

    public function test_choose_page_marks_premium_as_recommended(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertOk();
        $response->assertSee(__('payment.recommended_badge'));
    }

    public function test_checkout_one_time_redirects_to_billing_when_billing_details_are_incomplete(): void
    {
        config(['services.stripe.one_time_payment_enabled' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/payment/one-time');

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('info');
        $response->assertSessionHas('checkout_intent', ['type' => 'one_time']);
    }

    public function test_checkout_one_time_returns_404_when_one_time_payment_is_disabled(): void
    {
        config(['services.stripe.one_time_payment_enabled' => false]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/payment/one-time');

        $response->assertNotFound();
        $response->assertSessionMissing('checkout_intent');
    }

    public function test_choose_page_hides_the_one_time_payment_when_it_is_disabled(): void
    {
        config(['services.stripe.one_time_payment_enabled' => false]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertDontSee(route('payment.checkout.one-time'));
    }

    public function test_choose_page_offers_the_one_time_payment_when_it_is_enabled(): void
    {
        config(['services.stripe.one_time_payment_enabled' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment');

        $response->assertSee(route('payment.checkout.one-time'));
    }

    public function test_checkout_subscription_redirects_to_billing_when_billing_details_are_incomplete(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test']);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('info');
        $response->assertSessionHas('checkout_intent', ['type' => 'subscription', 'plan' => 'standard']);
    }

    /**
     * Az "azonnali teljesítés" kérése (2011/83/EU 8. cikk (8)): csak a jogszabályi elállási
     * joggal rendelkező (EU) usernek jelenik meg, a checkbox pedig csak ott, ahol az ÁSZF
     * checkbox-a is (config('legal-compliance.acceptance_mode')).
     */
    private function seedEuRegion(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        Cache::flush();
    }

    private function euUser(): User
    {
        $this->seedEuRegion();

        return User::factory()->compliant()->create(['default_country_code' => 'HU']);
    }

    public function test_choose_page_has_an_inactive_checkout_section_with_the_consent_checkbox_for_an_eu_user(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);

        $response = $this->actingAs($this->euUser())->get('/payment');

        $response->assertOk();
        $response->assertSee('id="checkout-subscription"', false);
        $response->assertSee('name="immediate_performance"', false);
        $response->assertSee(__('payment.checkout.consent_checkbox', ['days' => 14]));
        $response->assertSee(__('payment.checkout.start_button'));
        // A csomag kiválasztása nem indít fizetést: a kártyákon nincs saját űrlap.
        $response->assertSee('type="radio"', false);
        $response->assertSee('form="checkout-subscription"', false);
    }

    public function test_choose_page_shows_the_consent_checkbox_in_implicit_mode_too(): void
    {
        config(['legal-compliance.acceptance_mode' => 'implicit']);

        $response = $this->actingAs($this->euUser())->get('/payment');

        $response->assertOk();
        $response->assertSee('name="immediate_performance"', false);
        $response->assertSee(__('payment.checkout.consent_checkbox', ['days' => 14]));
    }

    public function test_choose_page_shows_no_withdrawal_consent_to_a_user_without_the_statutory_right(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);

        $response = $this->actingAs(User::factory()->create(['default_country_code' => 'US']))->get('/payment');

        $response->assertOk();
        $response->assertSee('id="checkout-subscription"', false);
        $response->assertDontSee('name="immediate_performance"', false);
        $response->assertDontSee(__('payment.checkout.consent_checkbox', ['days' => 14]));
    }

    public function test_checkout_subscription_requires_the_consent_checkbox_of_an_eu_user(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes', 'services.stripe.plans.standard' => 'price_standard_test']);

        $response = $this->actingAs($this->euUser())->from('/payment')->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertRedirect('/payment');
        $response->assertSessionHasErrorsIn('subscription', 'immediate_performance');
        $response->assertSessionMissing('checkout_intent');
    }

    public function test_checkout_subscription_requires_the_consent_checkbox_in_implicit_mode_too(): void
    {
        config(['legal-compliance.acceptance_mode' => 'implicit', 'services.stripe.plans.standard' => 'price_standard_test']);

        $response = $this->actingAs($this->euUser())->from('/payment')->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertSessionHasErrorsIn('subscription', 'immediate_performance');
    }

    public function test_checkout_subscription_needs_no_consent_from_a_user_without_the_statutory_right(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes', 'services.stripe.plans.standard' => 'price_standard_test']);

        $response = $this->actingAs(User::factory()->create(['default_country_code' => 'US']))->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('checkout_intent', ['type' => 'subscription', 'plan' => 'standard']);
    }

    public function test_the_consent_survives_the_detour_to_the_billing_details_page(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes', 'services.stripe.plans.standard' => 'price_standard_test']);

        $response = $this->actingAs($this->euUser())->post('/payment/subscription', ['plan' => 'standard', 'immediate_performance' => '1']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('checkout_intent', ['type' => 'subscription', 'plan' => 'standard', 'immediate_performance' => true]);
    }

    public function test_the_consent_is_recorded_and_confirmed_by_email_on_an_upgrade(): void
    {
        Notification::fake();
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedEuRegion();
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap();

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium', 'immediate_performance' => '1'])
            ->assertSessionHas('success');

        $record = app(PaymentRecordService::class)->getForUser($user->id)->first();
        $this->assertNotNull($record->immediate_performance_acknowledged_at);
        $this->assertSame('Premium', $record->immediate_performance_plan);
        Notification::assertSentTo($user, ImmediatePerformanceConfirmationNotification::class);
    }

    public function test_an_upgrade_without_the_consent_checkbox_is_rejected_before_touching_stripe(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedEuRegion();
        $user = $this->standardSubscriber();
        $stripe = $this->fakeStripeSubscriptionSwap();

        $this->actingAs($user)->from('/payment')->post('/payment/subscription', ['plan' => 'premium'])
            ->assertSessionHasErrorsIn('subscription', 'immediate_performance');

        $stripe->subscriptions->shouldNotHaveReceived('update');
        $this->assertSame('price_standard_test', $user->subscription('default')->stripe_price);
    }

    public function test_checkout_subscription_requires_a_valid_plan(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/payment/subscription', ['plan' => 'free']);

        $response->assertRedirect('/payment');
        $response->assertSessionHasErrors('plan', null, 'subscription');
    }

    public function test_checkout_subscription_redirects_back_when_no_price_is_configured(): void
    {
        config(['services.stripe.plans.standard' => null]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error');
    }

    public function test_checkout_subscription_blocks_downgrading_to_a_smaller_plan(): void
    {
        config([
            'services.stripe.plans.standard' => 'price_standard_test',
            'services.stripe.plans.premium' => 'price_premium_test',
        ]);
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_downgrade',
            'stripe_status' => 'active',
            'stripe_price' => 'price_premium_test',
            'quantity' => 1,
        ]);

        $response = $this->actingAs($user)->from('/payment')->post('/payment/subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error');
    }

    /**
     * Egy aktív Standard előfizetésű user, alapból teljes számlázási adatokkal.
     */
    private function standardSubscriber(bool $withBillingDetails = true): User
    {
        config([
            'services.stripe.plans.standard' => 'price_standard_test',
            'services.stripe.plans.premium' => 'price_premium_test',
        ]);
        $user = User::factory()->compliant()->create(['stripe_id' => 'cus_upgrade']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_upgrade',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);
        if ($withBillingDetails) {
            BillingAccount::create([
                'user_id' => $user->id,
                'name' => 'Teszt Elek',
                'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
            ]);
        }

        return $user;
    }

    /**
     * A Cashier swap() előbb lekéri a meglévő Stripe subscriptiont (a régi
     * tételt törlésre jelöli), majd egyetlen subscriptions->update()-tel
     * cseréli az árat. A Cashier a containerből kéri a StripeClient-et
     * (paraméterekkel, ezért instance() helyett bind() kell).
     *
     * A váltás után a controller a latest_invoice-ból (a különbözet
     * számlájából) köti a rekordot, függő váltásnál a számla kifizetésével
     * (paymentIntents->retrieve()) a megerősítő oldalra irányít.
     *
     * @param  bool  $paymentPending  a Stripe a váltást függőben tartja (pending
     *                                update): az update() válaszában még a régi tétel van
     * @param  string|null  $paymentIntentStatus  a különbözet PaymentIntent-jének
     *                                            állapota (null: a számlához nincs kifizetés)
     * @param  string  $latestInvoiceReason  a legutóbbi Stripe-számla oka - a váltáshoz
     *                                       kiállított számlánál subscription_update
     */
    private function fakeStripeSubscriptionSwap(bool $paymentPending = false, ?string $paymentIntentStatus = 'succeeded', string $latestInvoiceReason = 'subscription_update'): MockInterface
    {
        $this->freezeTime();
        $latestInvoice = [
            'id' => 'in_upgrade',
            'object' => 'invoice',
            'customer' => 'cus_upgrade',
            'billing_reason' => $latestInvoiceReason,
            'created' => now()->getTimestamp(),
            'payments' => ['object' => 'list', 'data' => $paymentIntentStatus === null ? [] : [
                ['object' => 'invoice_payment', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_upgrade']],
            ]],
        ];

        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = Mockery::mock();
        $stripe->subscriptions->shouldReceive('retrieve')->andReturn(StripeSubscription::constructFrom([
            'id' => 'sub_test_upgrade',
            'status' => 'active',
            'items' => ['object' => 'list', 'data' => [
                ['id' => 'si_standard', 'price' => ['id' => 'price_standard_test', 'recurring' => ['usage_type' => 'licensed']]],
            ]],
            'latest_invoice' => $latestInvoice,
        ]))->byDefault();
        $stripe->subscriptions->shouldReceive('update')->andReturn(StripeSubscription::constructFrom([
            'id' => 'sub_test_upgrade',
            'status' => 'active',
            'items' => ['object' => 'list', 'data' => [$paymentPending
                ? ['id' => 'si_standard', 'quantity' => 1, 'price' => ['id' => 'price_standard_test', 'product' => 'prod_standard']]
                : ['id' => 'si_premium', 'quantity' => 1, 'price' => ['id' => 'price_premium_test', 'product' => 'prod_premium']],
            ]],
            'pending_update' => $paymentPending ? ['expires_at' => 1_790_082_800] : null,
        ]))->byDefault();
        $stripe->paymentIntents = Mockery::mock();
        $stripe->paymentIntents->shouldReceive('retrieve')->with('pi_upgrade')->andReturn(PaymentIntent::constructFrom([
            'id' => 'pi_upgrade',
            'status' => $paymentIntentStatus ?? 'canceled',
            'amount' => 150000,
            'currency' => 'huf',
        ]))->byDefault();

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    public function test_upgrading_an_active_subscription_swaps_the_price_and_invoices_the_difference_immediately(): void
    {
        $user = $this->standardSubscriber();
        $stripe = $this->fakeStripeSubscriptionSwap();

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('success');

        $stripe->subscriptions->shouldHaveReceived('update')->with('sub_test_upgrade', Mockery::on(
            fn (array $payload) => $payload['proration_behavior'] === 'always_invoice'
                && $payload['payment_behavior'] === 'pending_if_incomplete'
                && collect($payload['items'])->contains(fn (array $item) => ($item['price'] ?? null) === 'price_premium_test')
                && collect($payload['items'])->contains(fn (array $item) => ($item['id'] ?? null) === 'si_standard' && ($item['deleted'] ?? false) === true)
        ))->once();

        $this->assertSame('price_premium_test', $user->subscription('default')->stripe_price);

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE, $records->first()->type);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $records->first()->status);
        $this->assertSame('in_upgrade', $records->first()->stripe_invoice_id);
    }

    /**
     * 3D Secure-t kérő (vagy elutasított) különbözetnél a Stripe a váltást
     * függőben tartja: a user a régi csomagján marad, és a Cashier megerősítő
     * oldalára kerül. Korábban a helyi ár már az új csomagé lett, az állapot
     * past_due, és a user Free-re esett.
     */
    public function test_an_upgrade_whose_payment_needs_confirmation_keeps_the_current_plan_and_redirects_to_the_payment_page(): void
    {
        Notification::fake();
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedEuRegion();
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap(paymentPending: true, paymentIntentStatus: 'requires_action');

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium', 'immediate_performance' => '1']);

        $response->assertRedirect(route('cashier.payment', ['pi_upgrade', 'redirect' => route('payment.choose')]));
        $this->assertSame('price_standard_test', $user->subscription('default')->stripe_price);
        $this->assertSame(SubscriptionPlan::Standard, SubscriptionPlan::forUser($user->fresh()));

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertSame(PaymentRecordService::STATUS_PENDING, $record->status);
        $this->assertSame('in_upgrade', $record->stripe_invoice_id);
        $this->assertSame('Premium', $record->immediate_performance_plan);
        Notification::assertNotSentTo($user, ImmediatePerformanceConfirmationNotification::class);
    }

    public function test_an_upgrade_without_a_payable_difference_tells_the_user_that_the_plan_did_not_change(): void
    {
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap(paymentPending: true, paymentIntentStatus: null);

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error', __('payment.plan_change_payment_failed'));
        $this->assertSame('price_standard_test', $user->subscription('default')->stripe_price);
    }

    /**
     * Ha a legutóbbi Stripe-számla nem a váltásé (pl. a váltásról nem készült
     * új számla), a kérés önálló rekordba kerül, nem egy másik fizetésébe.
     */
    /**
     * A checkout indításakor felismert ország a számla helybizonyítéka (lásd
     * CreatePendingInvoiceJob) - a fizetési rekord őrzi meg a webhookig.
     */
    public function test_an_upgrade_records_the_country_detected_at_checkout(): void
    {
        Notification::fake();
        config(['legal-compliance.acceptance_mode' => 'checkboxes', 'legal-compliance.trust_country_header' => true]);
        $this->seedEuRegion();
        LegalCountry::create(['legal_region_id' => LegalRegion::where('code', 'EU')->value('id'), 'name' => 'Austria', 'code' => 'AT', 'default_locale' => 'de']);
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap();

        $this->actingAs($user)->withHeaders(['X-Country-Code' => 'at'])
            ->post('/payment/subscription', ['plan' => 'premium', 'immediate_performance' => '1'])
            ->assertSessionHas('success');

        $this->assertSame('AT', app(PaymentRecordService::class)->getForUser($user->id)->sole()->request_country);
    }

    /**
     * Nem megbízható fejlécnél az alapértelmezett ország (HU) hamis
     * bizonyíték lenne - ilyenkor nincs rögzített ország.
     */
    public function test_an_upgrade_records_no_country_when_the_country_header_is_not_trusted(): void
    {
        Notification::fake();
        config(['legal-compliance.acceptance_mode' => 'checkboxes', 'legal-compliance.trust_country_header' => false]);
        $this->seedEuRegion();
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap();

        $this->actingAs($user)->withHeaders(['X-Country-Code' => 'AT'])
            ->post('/payment/subscription', ['plan' => 'premium', 'immediate_performance' => '1'])
            ->assertSessionHas('success');

        $this->assertNull(app(PaymentRecordService::class)->getForUser($user->id)->sole()->request_country);
    }

    public function test_an_upgrade_without_its_own_stripe_invoice_records_the_request_separately(): void
    {
        Notification::fake();
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedEuRegion();
        $user = $this->standardSubscriber();
        $this->fakeStripeSubscriptionSwap(latestInvoiceReason: 'subscription_cycle');

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium', 'immediate_performance' => '1'])
            ->assertSessionHas('success');

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertNull($record->stripe_invoice_id);
        $this->assertSame('Premium', $record->immediate_performance_plan);
    }

    /**
     * A lemondott, de még futó előfizetés csomagváltása visszavonja a
     * lemondást - pending_if_incomplete mellett a Stripe ezt külön hívásban
     * kéri.
     */
    public function test_upgrading_a_cancelled_subscription_on_its_grace_period_resumes_it(): void
    {
        $user = $this->standardSubscriber();
        $user->subscription('default')->forceFill(['ends_at' => now()->addDays(10)])->save();
        $stripe = $this->fakeStripeSubscriptionSwap();

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium'])
            ->assertSessionHas('success');

        $stripe->subscriptions->shouldHaveReceived('update')->with('sub_test_upgrade', ['cancel_at_period_end' => false])->once();
    }

    public function test_upgrading_keeps_the_current_plan_when_stripe_fails(): void
    {
        $user = $this->standardSubscriber();
        $stripe = $this->fakeStripeSubscriptionSwap();
        $stripe->subscriptions->shouldReceive('update')->andThrow(ApiConnectionException::factory('Stripe nem elérhető.'));

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error', __('payment.plan_change_failed'));

        $this->assertSame('price_standard_test', $user->subscription('default')->stripe_price);

        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));
    }

    public function test_upgrading_without_complete_billing_details_redirects_to_billing_before_touching_stripe(): void
    {
        $user = $this->standardSubscriber(withBillingDetails: false);
        $stripe = $this->fakeStripeSubscriptionSwap();

        $response = $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('checkout_intent', ['type' => 'subscription', 'plan' => 'premium']);

        $stripe->subscriptions->shouldNotHaveReceived('update');
    }

    public function test_checkout_event_invite_subscription_redirects_to_billing_when_billing_details_are_incomplete(): void
    {
        config([
            'services.stripe.event_invites_enabled' => true,
            'services.stripe.event_invite_plans.standard' => 'price_event_invite_standard_test',
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/payment/event-invite-subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('info');
        $response->assertSessionHas('checkout_intent', ['type' => 'event_invite_subscription', 'plan' => 'standard']);
    }

    public function test_checkout_event_invite_subscription_requires_a_valid_plan(): void
    {
        config(['services.stripe.event_invites_enabled' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/payment/event-invite-subscription', ['plan' => 'free']);

        $response->assertRedirect('/payment');
        $response->assertSessionHasErrors('plan', null, 'event_invite_subscription');
    }

    public function test_checkout_event_invite_subscription_redirects_back_when_no_price_is_configured(): void
    {
        config([
            'services.stripe.event_invites_enabled' => true,
            'services.stripe.event_invite_plans.standard' => null,
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/payment/event-invite-subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error');
    }

    /**
     * Egy aktív MATCH-előfizetés (SubscriptionPlan, "default" típus) nem
     * befolyásolhatja az esemény-meghívás csomagváltást - a két
     * csomag-létra teljesen független Cashier subscription "type"-pal
     * megy (lásd App\Contracts\PurchasablePlan::subscriptionType()).
     */
    public function test_checkout_event_invite_subscription_ignores_an_active_match_subscription(): void
    {
        config([
            'services.stripe.event_invites_enabled' => true,
            'services.stripe.plans.platinum' => 'price_match_platinum_test',
            'services.stripe.event_invite_plans.standard' => 'price_event_invite_standard_test',
        ]);
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_match_platinum',
            'stripe_status' => 'active',
            'stripe_price' => 'price_match_platinum_test',
            'quantity' => 1,
        ]);

        // Ha az esemény-meghívás váltás téves módon a match-előfizetést
        // nézné, ez egy (Platinumról Standardra) downgrade-nek tűnne és
        // elutasítaná - mivel viszont nincs aktív event_invites
        // előfizetése, ez egy ÚJ checkout-nak (billing.edit redirect) kell
        // számítania, nem downgrade-hibának.
        $response = $this->actingAs($user)->from('/payment')->post('/payment/event-invite-subscription', ['plan' => 'standard']);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('info');
        $response->assertSessionDoesntHaveErrors();
    }

    public function test_checkout_subscription_blocks_switching_to_the_same_plan(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test']);
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_same_plan',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);

        $response = $this->actingAs($user)->from('/payment')->post('/payment/subscription', ['plan' => 'standard']);

        // Jellemzően dupla kattintás második kérése (az első már átváltott) -
        // nem hiba, hanem tájékoztatás.
        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('info', __('payment.plan_already_active', ['plan' => SubscriptionPlan::Standard->label()]));
    }

    /**
     * Egy már nyitott Checkout Session mellé (dupla kattintás, második fül)
     * nem indul második - az ugyanarra a csomagra indított kérés a meglévőre
     * kerül vissza, új fizetési rekord nélkül.
     */
    public function test_a_second_checkout_for_the_same_plan_resumes_the_open_checkout_session(): void
    {
        $user = $this->userReadyForANewSubscription();
        OpenCheckoutSession::remember($user->id, 'default', 'cs_open_1', 'https://checkout.stripe.test/cs_open_1', 'price_standard_test', now()->addHour()->getTimestamp());
        $this->fakeStripeCheckoutSession('open');

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'standard'])
            ->assertRedirect('https://checkout.stripe.test/cs_open_1');

        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));
    }

    /**
     * A fizetés és a webhook feldolgozása közötti percekben a user még nem
     * látszik előfizetőnek - ilyenkor sem indulhat második előfizetés.
     */
    public function test_a_checkout_waiting_for_its_webhook_does_not_start_a_second_subscription(): void
    {
        $user = $this->userReadyForANewSubscription();
        OpenCheckoutSession::remember($user->id, 'default', 'cs_paid_1', 'https://checkout.stripe.test/cs_paid_1', 'price_standard_test', now()->addHour()->getTimestamp());
        $this->fakeStripeCheckoutSession('complete');

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'premium'])
            ->assertRedirect(route('payment.choose'))
            ->assertSessionHas('info', __('payment.checkout_processing'));

        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));
    }

    /**
     * A sikertelen megújítás utáni (past_due) előfizetésnél a user Free-t lát,
     * de a Stripe tovább próbálja beszedni a nyitott számlát. Új előfizetés
     * előtt a régit lemondjuk, a számláját érvénytelenítjük - különben ha a
     * régi kártya újra működik, két előfizetésért fizetne.
     */
    public function test_a_new_subscription_cancels_the_past_due_one_and_voids_its_open_invoice(): void
    {
        $user = $this->userReadyForANewSubscription();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_past_due',
            'stripe_status' => 'past_due',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);
        OpenCheckoutSession::remember($user->id, 'default', 'cs_open_1', 'https://checkout.stripe.test/cs_open_1', 'price_standard_test', now()->addHour()->getTimestamp());
        $stripe = $this->fakeStripeCheckoutSessionWithStaleSubscription();

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'standard'])
            ->assertRedirect('https://checkout.stripe.test/cs_open_1');

        $stripe->subscriptions->shouldHaveReceived('cancel')->once()->with('sub_past_due', ['prorate' => false]);
        $stripe->invoices->shouldHaveReceived('voidInvoice')->once()->with('in_past_due');
        $this->assertTrue($user->subscriptions()->where('stripe_id', 'sub_past_due')->sole()->ended());
    }

    public function test_no_new_subscription_starts_while_the_past_due_one_cannot_be_cancelled(): void
    {
        $user = $this->userReadyForANewSubscription();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_past_due',
            'stripe_status' => 'past_due',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);
        $stripe = $this->fakeStripeCheckoutSessionWithStaleSubscription();
        $stripe->subscriptions->shouldReceive('cancel')->andThrow(ApiConnectionException::factory('Stripe nem elérhető.'));

        $this->actingAs($user)->post('/payment/subscription', ['plan' => 'standard'])
            ->assertRedirect(route('payment.choose'))
            ->assertSessionHas('error', __('payment.subscription_start_failed'));

        $stripe->checkout->sessions->shouldNotHaveReceived('retrieve');
        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));
    }

    private function fakeStripeCheckoutSessionWithStaleSubscription(): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->checkout = (object) ['sessions' => Mockery::spy()];
        $stripe->checkout->sessions->shouldReceive('retrieve')->andReturn(StripeCheckoutSession::constructFrom(['id' => 'cs_open_1', 'status' => 'open']));
        $stripe->subscriptions = Mockery::spy();
        $stripe->subscriptions->shouldReceive('cancel')->andReturn(StripeSubscription::constructFrom(['id' => 'sub_past_due', 'status' => 'canceled']))->byDefault();
        $stripe->invoices = Mockery::spy();
        $stripe->invoices->shouldReceive('all')->with(['subscription' => 'sub_past_due', 'status' => 'open'])->andReturn(StripeCollection::constructFrom([
            'object' => 'list',
            'has_more' => false,
            'data' => [['id' => 'in_past_due', 'object' => 'invoice', 'status' => 'open']],
        ]));
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    private function userReadyForANewSubscription(): User
    {
        config([
            'services.stripe.plans.standard' => 'price_standard_test',
            'services.stripe.plans.premium' => 'price_premium_test',
        ]);
        $user = User::factory()->compliant()->create(['stripe_id' => 'cus_new_subscriber']);
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);

        return $user;
    }

    private function fakeStripeCheckoutSession(string $status): MockInterface
    {
        $sessions = Mockery::spy();
        $sessions->shouldReceive('retrieve')->andReturn(StripeCheckoutSession::constructFrom(['id' => 'cs_test', 'status' => $status]));
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->checkout = (object) ['sessions' => $sessions];
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $sessions;
    }

    /**
     * A Stripe Tax csak akkor kapcsolódik be egy ÚJ Checkout Session-ön
     * (lásd PaymentController::taxCheckoutOptions()), ha a Stripe fiókban
     * ténylegesen be van állítva - amíg config('services.stripe.
     * automatic_tax_enabled') alapból false, a checkout PONTOSAN úgy
     * viselkedik, mint korábban (üres opciók).
     */
    public function test_tax_checkout_options_are_empty_by_default(): void
    {
        config(['services.stripe.automatic_tax_enabled' => false]);

        $method = new ReflectionMethod(PaymentController::class, 'taxCheckoutOptions');
        $method->setAccessible(true);

        $this->assertSame([], $method->invoke(new PaymentController, User::factory()->create()));
    }

    /**
     * A Checkout nem kér külön címet: a Stripe Tax a Customer címe (a
     * számlázási cím, lásd User::stripeAddress()) alapján adóz.
     */
    public function test_tax_checkout_options_enable_automatic_tax_when_configured(): void
    {
        config(['services.stripe.automatic_tax_enabled' => true]);

        $method = new ReflectionMethod(PaymentController::class, 'taxCheckoutOptions');
        $method->setAccessible(true);

        $this->assertSame([
            'automatic_tax' => ['enabled' => true],
        ], $method->invoke(new PaymentController, User::factory()->create()));
    }

    public function test_the_stripe_customer_address_is_the_billing_address(): void
    {
        $user = User::factory()->create();

        $this->assertSame([], $user->stripeAddress());

        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Test User',
            'billing_address' => new BillingAddressData('US', '04101', 'Portland', '1 Main St.', 'ME'),
        ]);

        $this->assertSame([
            'line1' => '1 Main St.',
            'postal_code' => '04101',
            'city' => 'Portland',
            'country' => 'US',
            'state' => 'ME',
        ], $user->refresh()->stripeAddress());
    }

    public function test_history_page_renders_the_users_payment_records(): void
    {
        $user = User::factory()->create();
        app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->get('/payment/history');

        $response->assertOk();
        $response->assertViewIs('payment.history');
        $response->assertViewHas('payments', fn ($payments) => $payments->count() === 1);
    }

    public function test_history_page_only_shows_the_authenticated_users_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(PaymentRecordService::class)->createPending($otherUser->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->get('/payment/history');

        $response->assertOk();
        $response->assertViewHas('payments', fn ($payments) => $payments->isEmpty());
    }

    public function test_history_page_displays_huf_amounts_in_major_units_not_fillér(): void
    {
        $user = User::factory()->create();
        // A Stripe-tól (és a PaymentRecordService-en keresztül a DynamoDB-be)
        // mindig legkisebb-pénznemegységben (fillér) érkező/tárolt összeg -
        // lásd LocalizedPriceService::formatAmount() docblockja.
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, 'succeeded', [
            'amount' => 999000,
            'currency' => 'huf',
        ]);

        $response = $this->actingAs($user)->get('/payment/history');

        $response->assertOk();
        $response->assertSee('9 990 HUF');
        $response->assertDontSee('999 000');
    }

    public function test_success_page_renders(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment/success');

        $response->assertOk();
        $response->assertViewIs('payment.success');
        $response->assertViewHas('paymentRecordId', null);
    }

    public function test_success_page_passes_the_payment_record_id_through_to_the_view(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->get(route('payment.success', ['payment_record_id' => $record->id]));

        $response->assertOk();
        $response->assertViewHas('paymentRecordId', $record->id);
    }

    public function test_status_returns_the_current_state_of_a_pending_payment_record(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->getJson(route('payment.status', ['payment_record_id' => $record->id]));

        $response->assertOk();
        $response->assertJson(['status' => PaymentRecordService::STATUS_PENDING]);
    }

    public function test_status_reflects_a_webhook_processed_record(): void
    {
        $user = User::factory()->create();
        $service = app(PaymentRecordService::class);
        $record = $service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED);

        $response = $this->actingAs($user)->getJson(route('payment.status', ['payment_record_id' => $record->id]));

        $response->assertOk();
        $response->assertJson(['status' => PaymentRecordService::STATUS_SUCCEEDED]);
    }

    /**
     * A payment/success oldal (resources/js/payment-success.js renderDetails())
     * ezekre a mezőkre támaszkodik a tranzakció-adatok (dátum, típus, összeg,
     * tranzakció-/előfizetés-azonosító) megjelenítéséhez - ez a teszt lefedi,
     * hogy a StripeWebhookController által ténylegesen beírt mezők (lásd
     * handleCheckoutSessionCompleted()) mind visszaérkeznek a JSON-ban.
     */
    public function test_status_returns_all_transaction_details_once_the_webhook_has_populated_them(): void
    {
        $user = User::factory()->create();
        $service = app(PaymentRecordService::class);
        $record = $service->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        $service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED, [
            'stripe_checkout_session_id' => 'cs_test_123',
            'stripe_payment_intent_id' => 'pi_test_456',
            'stripe_subscription_id' => 'sub_test_789',
            'stripe_customer_id' => 'cus_test_abc',
            'amount' => 999000,
            'currency' => 'huf',
        ]);

        $response = $this->actingAs($user)->getJson(route('payment.status', ['payment_record_id' => $record->id]));

        $response->assertOk();
        $response->assertJson([
            'status' => PaymentRecordService::STATUS_SUCCEEDED,
            'type' => PaymentRecordService::TYPE_SUBSCRIPTION,
            'amount' => 999000,
            'currency' => 'huf',
            'transactionId' => 'pi_test_456',
            'subscriptionId' => 'sub_test_789',
            'checkoutSessionId' => 'cs_test_123',
            'customerId' => 'cus_test_abc',
        ]);
        $response->assertJsonStructure(['typeLabel', 'label', 'amountFormatted', 'date', 'dateFormatted']);
    }

    public function test_status_omits_stripe_ids_for_a_still_pending_record(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->getJson(route('payment.status', ['payment_record_id' => $record->id]));

        $response->assertOk();
        $response->assertJson([
            'transactionId' => null,
            'subscriptionId' => null,
            'amountFormatted' => null,
        ]);
    }

    public function test_history_rows_link_to_the_payment_details(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->actingAs($user)->get('/payment/history')
            ->assertOk()
            ->assertSee('data-row-href="'.route('payment.history.show', $record->id).'"', false);
    }

    /**
     * Az előzményekből megnyitva ugyanaz a nézet, mint visszairányítás után,
     * de a GA4 "purchase" eseményt nem szabad újra elküldeni.
     */
    public function test_history_details_show_the_success_view_without_purchase_tracking(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->actingAs($user)->get(route('payment.history.show', $record->id))
            ->assertOk()
            ->assertViewIs('payment.success')
            ->assertViewHas('paymentRecordId', $record->id)
            ->assertSee('data-track-purchase="0"', false)
            ->assertSee(__('payment.details.title'))
            ->assertSee(route('payment.history'));
    }

    public function test_history_details_return_404_for_another_users_payment_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($otherUser->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->actingAs($user)->get(route('payment.history.show', $record->id))->assertNotFound();
    }

    public function test_status_returns_404_for_another_users_payment_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($otherUser->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($user)->getJson(route('payment.status', ['payment_record_id' => $record->id]));

        $response->assertNotFound();
    }

    public function test_status_returns_404_without_a_payment_record_id(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/payment/status');

        $response->assertNotFound();
    }

    public function test_cancel_redirects_to_choose_with_an_info_message(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/payment/cancel');

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('info');
    }

    public function test_cancel_marks_the_pending_payment_record_as_canceled_when_given_its_id(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->actingAs($user)->get(route('payment.cancel', ['payment_record_id' => $record->id]));

        $updated = app(PaymentRecordService::class)->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_CANCELED, $updated->status);
    }

    public function test_cancel_does_not_overwrite_an_already_succeeded_record(): void
    {
        $user = User::factory()->create();
        $service = app(PaymentRecordService::class);
        $record = $service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED);

        $this->actingAs($user)->get(route('payment.cancel', ['payment_record_id' => $record->id]));

        $updated = $service->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
    }
}
