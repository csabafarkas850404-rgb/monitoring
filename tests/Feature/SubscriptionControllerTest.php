<?php

namespace Tests\Feature;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundRuleCode;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CancelSubscriptionJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Stripe\BillingPortal\Session as BillingPortalSession;
use Stripe\Collection as StripeCollection;
use Stripe\Exception\ApiConnectionException;
use Stripe\Refund as StripeRefund;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;
use Stripe\SubscriptionItem as StripeSubscriptionItem;
use Tests\TestCase;

/**
 * A cancel()/refund()/portal() Stripe-ot érintő ágai a Cashier::stripe()-on
 * keresztül a containerből kért StripeClient-et használják - a tesztek ezt
 * egy dublőrrel cserélik (lásd fakeStripe()), így a sikeres és a Stripe-
 * hibás ágak is valódi hálózati hívás nélkül futnak.
 */
class SubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    private ?FakeInvoiceProvider $invoiceProvider = null;

    public function test_index_shows_the_free_plan_without_a_subscription(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/subscription');

        $response->assertViewIs('subscription.index');
        $response->assertSee(__('subscription.no_subscription_intro'));
        $response->assertDontSee(route('subscription.cancel'));
    }

    /**
     * Az esemény-meghívó csomagok funkciója még nincs kész, ezért alapból
     * kikapcsolt (config/services.php stripe.event_invites_enabled): a
     * kártya nem látszik, kivéve ha a usernek már van aktív event_invites
     * előfizetése - azt kezelnie kell tudni.
     */
    public function test_index_hides_the_event_invite_card_by_default(): void
    {
        $this->assertFalse(config('services.stripe.event_invites_enabled'));

        $this->actingAs(User::factory()->create())
            ->get('/subscription')
            ->assertOk()
            ->assertViewHas('showEventInvites', false)
            ->assertDontSee(__('payment.event_invites.title'));
    }

    public function test_index_shows_the_event_invite_card_when_enabled(): void
    {
        config(['services.stripe.event_invites_enabled' => true]);

        $this->actingAs(User::factory()->create())
            ->get('/subscription')
            ->assertOk()
            ->assertViewHas('showEventInvites', true)
            ->assertSee(__('payment.event_invites.title'));
    }

    public function test_index_still_shows_the_event_invite_card_for_an_existing_event_invite_subscriber(): void
    {
        config(['services.stripe.event_invites_enabled' => false]);

        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'event_invites',
            'stripe_id' => 'sub_test_event_invites',
            'stripe_status' => 'active',
            'stripe_price' => 'price_event_invite_standard_test',
            'quantity' => 1,
        ]);

        $this->actingAs($user)
            ->get('/subscription')
            ->assertOk()
            ->assertViewHas('showEventInvites', true)
            ->assertSee(__('payment.event_invites.title'));
    }

    /**
     * Az ár a LocalizedPriceService napi cache-éből jön (a vevő HU számlázási
     * címe alapján forintban) - így a teszt nem hív Stripe-ot.
     */
    public function test_index_shows_the_current_plan_with_its_price_and_the_cancel_and_refund_buttons(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test', 'cashier.secret' => 'sk_test_dummy']);
        $user = $this->subscribedUser();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        Cache::put('stripe_price_localized:price_standard_test:huf', ['amount' => 299_000, 'currency' => 'HUF'], now()->addDay());

        $response = $this->actingAs($user)->get('/subscription');

        $response->assertSeeInOrder([__('subscription.current_plan'), 'Standard', '990 HUF']);
        $response->assertSee(__('subscription.cancel_button'));
        $response->assertSee(__('subscription.refund_button'));
        $response->assertDontSee(__('subscription.no_subscription_intro'));
    }

    public function test_index_shows_the_end_date_instead_of_the_cancel_buttons_on_the_grace_period(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test']);
        $this->travelTo('2026-01-10 12:00:00');
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_grace_index',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
            'ends_at' => '2026-01-31 00:00:00',
        ]);

        $response = $this->actingAs($user)->get('/subscription');

        $response->assertSee(__('subscription.grace_period_badge', ['date' => '2026.01.31.']));
        $response->assertDontSee(route('subscription.cancel'));
        $response->assertDontSee(route('subscription.refund'));
    }

    public function test_a_guest_is_redirected_to_login_for_cancel(): void
    {
        $this->post('/subscription/cancel')->assertRedirect(route('login'));
    }

    public function test_a_guest_is_redirected_to_login_for_refund(): void
    {
        $this->post('/subscription/refund')->assertRedirect(route('login'));
    }

    public function test_cancel_returns_an_error_without_an_active_subscription(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/subscription/cancel');

        $response->assertRedirect(route('subscription.index'));
        $response->assertSessionHas('error');
    }

    public function test_refund_returns_an_error_without_an_active_subscription(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->post('/subscription/refund');

        $response->assertRedirect(route('subscription.index'));
        $response->assertSessionHas('error');
    }

    public function test_a_guest_is_redirected_to_login_for_portal(): void
    {
        $this->get('/subscription/portal')->assertRedirect(route('login'));
    }

    public function test_portal_redirects_with_an_info_message_without_a_stripe_customer(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/payment')->get('/subscription/portal');

        $response->assertRedirect(route('subscription.index'));
        $response->assertSessionHas('info');
    }

    public function test_cancel_returns_an_info_message_when_already_on_grace_period(): void
    {
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_grace',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
            'ends_at' => now()->addDays(5),
        ]);

        $response = $this->actingAs($user)->from('/payment')->post('/subscription/cancel');

        $response->assertRedirect(route('subscription.index'));
        $response->assertSessionHas('info');
    }

    public function test_cancel_ends_the_subscription_at_the_end_of_the_current_period(): void
    {
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.cancel'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('success', __('subscription.cancelled', ['date' => '2026.01.31.']));

        $stripe->subscriptions->shouldHaveReceived('update')->once()->with('sub_test_1', ['cancel_at_period_end' => true]);
        $this->assertSame('2026-01-31 00:00:00', $user->subscription('default')->ends_at->toDateTimeString());
    }

    public function test_cancel_keeps_the_subscription_when_stripe_fails(): void
    {
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();
        $stripe->subscriptions->shouldReceive('update')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.cancel'))
            ->assertSessionHas('error', __('subscription.cancel_failed'));

        $this->assertNull($user->subscription('default')->ends_at);
    }

    public function test_portal_redirects_to_the_stripe_billing_portal(): void
    {
        $user = $this->subscribedUser();
        $this->fakeStripe();

        $this->actingAs($user)->get(route('subscription.portal'))
            ->assertRedirect('https://billing.stripe.test/session/1');
    }

    public function test_refund_refunds_the_unused_part_and_ends_the_subscription(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $invoice = $this->issuedInvoice($user, 3000);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('success', __('subscription.refund_success'));

        $stripe->refunds->shouldHaveReceived('create')->once()->with(
            ['payment_intent' => 'pi_test_1', 'amount' => 2000],
            ['idempotency_key' => 'voluntary_refund:pi_test_1'],
        );
        $stripe->subscriptions->shouldHaveReceived('cancel')->once();
        $creditNote = Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $invoice->id)->sole();
        $this->assertSame(-2000, $creditNote->total);
        $this->assertSame(InvoiceStatus::Pending, $creditNote->status);
        Bus::assertDispatched(CreatePartialCreditNoteJob::class);
        Bus::assertNotDispatched(CancelInvoiceJob::class);
        $refund = Refund::sole();
        $this->assertSame(2000, $refund->amount);
        $this->assertSame(RefundRuleCode::DefaultGoodwillProrata, $refund->rule_code);
        $this->assertSame('re_test_1', $refund->provider_refund_id);
        $this->assertFalse($user->subscription('default')->valid());
    }

    /**
     * A kifizetés számlája még nincs kiállítva: a helyesbítés nem indul (a
     * kiállítatlan számla nem helyesbíthető), a Refund-sor invoice_id nélkül
     * vár, és a számla kiállításakor helyesbítődik. Korábban a helyesbítés
     * job a kiállítatlan számlán elhasalt, vagy számla híján elmaradt.
     */
    public function test_a_refund_before_the_invoice_is_issued_defers_the_credit_note(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $pendingInvoice = $this->app->make(InvoiceService::class)->createPendingInvoice(
            $billingAccount,
            'sub-refund-test:pending',
            [new InvoiceItemData('Előfizetés', 1, 'db', 3000, 'gross', new TaxData('27%'))],
            InvoicePaymentMethod::Card,
            stripePaymentIntentId: 'pi_test_1',
        );
        $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('success', __('subscription.refund_success'));

        $this->assertNull(Refund::sole()->invoice_id);
        $this->assertSame(0, Invoice::where('type', InvoiceType::CreditNote)->count());
        Bus::assertNotDispatched(CreatePartialCreditNoteJob::class);
        Bus::assertNotDispatched(CancelInvoiceJob::class);
        $this->assertSame(InvoiceStatus::Pending, $pendingInvoice->fresh()->status);
    }

    public function test_refund_at_the_start_of_the_period_cancels_the_whole_invoice(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $this->travelTo('2026-01-01 00:00:00');
        $user = $this->subscribedUser();
        $this->issuedInvoice($user, 3000);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('success');

        $stripe->refunds->shouldHaveReceived('create')->once()->with(
            ['payment_intent' => 'pi_test_1', 'amount' => 3000],
            ['idempotency_key' => 'voluntary_refund:pi_test_1'],
        );
        Bus::assertDispatched(CancelInvoiceJob::class);
        Bus::assertNotDispatched(CreatePartialCreditNoteJob::class);
    }

    public function test_refund_after_the_period_has_ended_refunds_nothing(): void
    {
        $this->travelTo('2026-02-05 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_zero'));

        $stripe->refunds->shouldNotHaveReceived('create');
        $stripe->subscriptions->shouldNotHaveReceived('cancel');
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_refund_keeps_the_subscription_when_the_stripe_refund_fails(): void
    {
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('error', __('subscription.refund_process_failed'));

        $stripe->subscriptions->shouldNotHaveReceived('cancel');
        $this->assertDatabaseCount('refunds', 0);
        $this->assertTrue($user->subscription('default')->valid());
    }

    public function test_refund_is_recorded_even_if_ending_the_subscription_fails(): void
    {
        Queue::fake([CancelSubscriptionJob::class]);
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();
        $stripe->subscriptions->shouldReceive('cancel')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_partial_failure'));

        $this->assertSame(2000, Refund::sole()->amount);
    }

    /**
     * A fel nem használt időt a visszautalás már kifizette - a lemondás nem
     * adhat mellé időarányos Stripe-jóváírást, amit a user következő számlája
     * még egyszer levonna.
     */
    public function test_refund_ends_the_subscription_without_a_proration_credit(): void
    {
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('success', __('subscription.refund_success'));

        $stripe->subscriptions->shouldHaveReceived('cancel')->once()->with('sub_test_1', ['prorate' => false]);
    }

    /**
     * A visszautalás után elhasalt lemondást a háttérben újrapróbáljuk -
     * korábban a pénz visszament, de az előfizetés tovább futott és újra terhelt.
     */
    public function test_a_failed_cancellation_after_the_refund_is_retried_in_the_background(): void
    {
        Queue::fake([CancelSubscriptionJob::class]);
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();
        $stripe->subscriptions->shouldReceive('cancel')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_partial_failure'));

        Queue::assertPushed(CancelSubscriptionJob::class, fn (CancelSubscriptionJob $job) => $job->subscriptionId === $user->subscription('default')->id);
    }

    /**
     * Elhasalt lemondás után az előfizetés érvényes marad - egy újabb
     * kattintás ne térítse vissza még egyszer ugyanazt a kifizetést.
     */
    public function test_a_payment_that_was_already_refunded_is_not_refunded_again(): void
    {
        Queue::fake([CancelSubscriptionJob::class]);
        $this->travelTo('2026-01-11 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe();
        $stripe->subscriptions->shouldReceive('cancel')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_partial_failure'));
        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_already_refunded'));

        $stripe->refunds->shouldHaveReceived('create')->once();
        $this->assertSame(1, Refund::count());
    }

    public function test_refund_is_not_calculated_without_a_known_payment(): void
    {
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe(periodPaymentIntent: null);

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('error', __('subscription.refund_calc_failed'));

        $stripe->refunds->shouldNotHaveReceived('create');
    }

    /**
     * Csomagváltás után az időszaknak két kifizetése van: a díj (3000, a
     * teljes időszakra) és a váltás különbözete (1000, a jan. 11-i váltástól
     * az időszak végéig). Mindkettő a saját hátralévő arányában térül vissza,
     * a saját számlájára - korábban csak a legutóbbi kifizetésből, a
     * különbözetből számolt (itt 333 lett volna 1500 helyett). Az előző
     * időszak számlája (a tételei az időszak kezdetéig véget érnek) nem számít.
     */
    public function test_refund_after_a_plan_change_refunds_the_unused_part_of_every_payment_of_the_period(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $this->travelTo('2026-01-21 00:00:00');
        $user = $this->subscribedUser();
        $periodInvoice = $this->issuedInvoice($user, 3000);
        $changeInvoice = $this->issuedInvoice($user, 1000, 'pi_change');
        $stripe = $this->fakeStripe(invoices: [
            $this->paidInvoice('in_change', 1000, '2026-01-11', '2026-01-31', 'pi_change'),
            $this->paidInvoice('in_test_1', 3000, '2026-01-01', '2026-01-31', 'pi_test_1'),
            $this->paidInvoice('in_previous', 3000, '2025-12-01', '2026-01-01', 'pi_previous'),
        ]);
        $stripe->refunds->shouldReceive('create')->andReturnUsing(
            fn (array $params): StripeRefund => StripeRefund::constructFrom(['id' => 're_'.$params['payment_intent']]),
        );

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('success', __('subscription.refund_success'));

        $stripe->invoices->shouldHaveReceived('all')->once()->with([
            'subscription' => 'sub_test_1',
            'status' => 'paid',
            'created' => ['gte' => CarbonImmutable::parse('2025-12-31 00:00:00')->getTimestamp()],
            'limit' => 100,
            'expand' => ['data.payments'],
        ]);
        $stripe->refunds->shouldHaveReceived('create')->twice();
        $stripe->refunds->shouldHaveReceived('create')->with(['payment_intent' => 'pi_test_1', 'amount' => 1000], ['idempotency_key' => 'voluntary_refund:pi_test_1']);
        $stripe->refunds->shouldHaveReceived('create')->with(['payment_intent' => 'pi_change', 'amount' => 500], ['idempotency_key' => 'voluntary_refund:pi_change']);
        $this->assertSame(1000, Refund::where('stripe_payment_intent_id', 'pi_test_1')->sole()->amount);
        $this->assertSame(500, Refund::where('stripe_payment_intent_id', 'pi_change')->sole()->amount);
        $this->assertSame(-1000, Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $periodInvoice->id)->sole()->total);
        $this->assertSame(-500, Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $changeInvoice->id)->sole()->total);
        $stripe->subscriptions->shouldHaveReceived('cancel')->once();
    }

    /**
     * Ha az egyik kifizetés visszautalása elbukik, a többié visszamegy, az
     * előfizetés lezárul, a hiányzó összeg a hibajelentőbe kerül (kézzel kell
     * pótolni), a user pedig erről tájékoztatást kap.
     */
    public function test_a_payment_that_cannot_be_refunded_is_reported_while_the_others_are_refunded(): void
    {
        Exceptions::fake();
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $this->travelTo('2026-01-21 00:00:00');
        $user = $this->subscribedUser();
        $stripe = $this->fakeStripe(invoices: [
            $this->paidInvoice('in_change', 1000, '2026-01-11', '2026-01-31', 'pi_change'),
            $this->paidInvoice('in_test_1', 3000, '2026-01-01', '2026-01-31', 'pi_test_1'),
        ]);
        $stripe->refunds->shouldReceive('create')
            ->with(Mockery::on(fn (array $params): bool => $params['payment_intent'] === 'pi_change'), Mockery::any())
            ->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs($user)->post(route('subscription.refund'))
            ->assertSessionHas('info', __('subscription.refund_partially_refunded'));

        $this->assertSame('pi_test_1', Refund::sole()->stripe_payment_intent_id);
        $stripe->subscriptions->shouldHaveReceived('cancel')->once();
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'pi_change (500 huf)'));
    }

    /**
     * A refund a tételek Stripe-periódusát olvassa (Cashier
     * SubscriptionItem::currentPeriodStart()) - a tételből ne töltődjön újra
     * ugyanaz az előfizetés és a userje.
     */
    public function test_a_loaded_subscriptions_items_reuse_it_and_its_owner_without_queries(): void
    {
        $user = User::query()->find($this->subscribedUser()->id);
        $subscription = $user->subscription('default');
        $item = $subscription->items->first();

        DB::enableQueryLog();

        $this->assertSame($subscription, $item->subscription);
        $this->assertSame($user, $item->subscription->owner);
        $this->assertSame([], DB::getQueryLog());
    }

    private function subscribedUser(): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_test_1']);
        $subscription = $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_1',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);
        $subscription->items()->create([
            'stripe_id' => 'si_test_1',
            'stripe_product' => 'prod_test',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);

        return $user;
    }

    private function issuedInvoice(User $user, int $amount, string $paymentIntent = 'pi_test_1'): Invoice
    {
        // Egy tesztben több számla is készülhet - ugyanannál a providernél.
        $this->invoiceProvider ??= new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $this->invoiceProvider);

        $billingAccount = BillingAccount::firstOrCreate(['user_id' => $user->id], [
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice(
            $billingAccount,
            'sub-refund-test:'.$paymentIntent,
            [new InvoiceItemData('Előfizetés', 1, 'db', $amount, 'gross', new TaxData('27%'))],
            InvoicePaymentMethod::Card,
            stripePaymentIntentId: $paymentIntent,
        );

        return $service->issueInvoice($invoice)->fresh();
    }

    /**
     * A Cashier a containerből kéri a StripeClient-et (paraméterekkel, ezért
     * instance() helyett bind() kell). Az előfizetés időszaka 2026-01-01 -
     * 2026-01-31, a díja 3000 egység ($periodPaymentIntent, null: kézzel
     * fizetettnek jelölt számla); más számlák (pl. csomagváltás) az
     * $invoices-ban adhatók meg.
     *
     * @param  list<array<string, mixed>>|null  $invoices
     */
    private function fakeStripe(?string $periodPaymentIntent = 'pi_test_1', ?array $invoices = null): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);

        $stripe->subscriptionItems = Mockery::spy();
        $stripe->subscriptionItems->shouldReceive('retrieve')->andReturn(StripeSubscriptionItem::constructFrom([
            'id' => 'si_test_1',
            'current_period_start' => CarbonImmutable::parse('2026-01-01 00:00:00')->getTimestamp(),
            'current_period_end' => CarbonImmutable::parse('2026-01-31 00:00:00')->getTimestamp(),
        ]))->byDefault();

        $stripe->invoices = Mockery::spy();
        $stripe->invoices->shouldReceive('all')->andReturn(StripeCollection::constructFrom([
            'object' => 'list',
            'has_more' => false,
            'data' => $invoices ?? [$this->paidInvoice('in_test_1', 3000, '2026-01-01', '2026-01-31', $periodPaymentIntent)],
        ]))->byDefault();

        $stripe->subscriptions = Mockery::spy();
        $stripe->subscriptions->shouldReceive('retrieve')->andReturn(StripeSubscription::constructFrom(['id' => 'sub_test_1', 'status' => 'active']))->byDefault();
        $stripe->subscriptions->shouldReceive('update')->andReturn(StripeSubscription::constructFrom(['id' => 'sub_test_1', 'status' => 'active']))->byDefault();
        $stripe->subscriptions->shouldReceive('cancel')->andReturn(StripeSubscription::constructFrom(['id' => 'sub_test_1', 'status' => 'canceled']))->byDefault();

        $stripe->refunds = Mockery::spy();
        $stripe->refunds->shouldReceive('create')->andReturn(StripeRefund::constructFrom(['id' => 're_test_1']))->byDefault();

        $sessions = Mockery::spy();
        $sessions->shouldReceive('create')->andReturn(BillingPortalSession::constructFrom(['url' => 'https://billing.stripe.test/session/1']))->byDefault();
        $stripe->billingPortal = (object) ['sessions' => $sessions];

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    /**
     * Egy kifizetett Stripe-számla a tételei időszakával és a kifizetésével
     * (PaymentIntent nélkül: a Dashboardon kézzel fizetettnek jelölt számla).
     *
     * @return array<string, mixed>
     */
    private function paidInvoice(string $id, int $amount, string $coveredFrom, string $coveredUntil, ?string $paymentIntent): array
    {
        return [
            'object' => 'invoice',
            'id' => $id,
            'currency' => 'huf',
            'amount_paid' => $amount,
            'lines' => ['object' => 'list', 'has_more' => false, 'data' => [[
                'object' => 'line_item',
                'period' => [
                    'start' => CarbonImmutable::parse($coveredFrom)->getTimestamp(),
                    'end' => CarbonImmutable::parse($coveredUntil)->getTimestamp(),
                ],
            ]]],
            'payments' => ['object' => 'list', 'has_more' => false, 'data' => $paymentIntent === null ? [] : [[
                'object' => 'invoice_payment',
                'status' => 'paid',
                'amount_paid' => $amount,
                'payment' => ['type' => 'payment_intent', 'payment_intent' => $paymentIntent],
            ]]],
        ];
    }
}
