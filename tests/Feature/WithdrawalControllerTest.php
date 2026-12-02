<?php

namespace Tests\Feature;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\AbuseSignalKind;
use App\Enums\InvoicePaymentMethod;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Enums\WithdrawalRequestStatus;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CancelSubscriptionJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\Refund;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalReceivedNotification;
use App\Notifications\WithdrawalRequestedAdminNotification;
use App\Services\AbuseBlocklistService;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use App\Services\PaymentRecordService;
use App\Services\WithdrawalRequestService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\Refund as StripeRefund;
use Stripe\StripeClient;
use Stripe\SubscriptionItem as StripeSubscriptionItem;
use Tests\TestCase;

/**
 * Az Előfizetés oldal "Elállok" gombja (App\Http\Controllers\WithdrawalController,
 * App\Services\WithdrawalRequestService, WithdrawalRefundService): a jogszabályi (EU)
 * elállási joggal rendelkezőnek a visszajáró összeg azonnal, admin nélkül visszajár: az arányos rész,
 * ha a checkoutnál kérte az azonnali teljesítést (a fizetési rekord őrzi), egyébként a teljes összeg.
 */
class WithdrawalControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $usa = LegalRegion::create(['name' => 'USA', 'code' => 'US']);
        LegalCountry::create(['legal_region_id' => $usa->id, 'name' => 'United States', 'code' => 'US', 'default_locale' => 'en']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    /**
     * A user a checkoutnál kifejezetten kérte az azonnali teljesítést (lásd
     * PaymentController::immediatePerformanceAttributes()) - ettől arányos a visszatérítés.
     */
    private function recordImmediatePerformanceRequest(User $user): void
    {
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, PaymentRecordService::STATUS_SUCCEEDED, [
            'stripe_subscription_id' => 'sub_withdraw_1',
            'immediate_performance_acknowledged_at' => now()->toIso8601String(),
            'immediate_performance_plan' => 'Standard',
        ]);
    }

    /**
     * A Cashier az előfizetés időszakát a Stripe tételéből olvassa (lásd
     * WithdrawalRequestService::submit()): a 30 napos időszak 3 napja telt el.
     */
    private function withBillingPeriod(User $user, int $daysElapsed = 3, int $daysTotal = 30): void
    {
        $subscription = $user->subscription('default');
        $subscription->items()->create([
            'stripe_id' => 'si_withdraw_1',
            'stripe_product' => 'prod_test',
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
        $subscription->load('items');

        $stripeItem = StripeSubscriptionItem::constructFrom([
            'id' => 'si_withdraw_1',
            'current_period_start' => now()->subDays($daysElapsed)->getTimestamp(),
            'current_period_end' => now()->addDays($daysTotal - $daysElapsed)->getTimestamp(),
        ]);
        $this->periodItem = $stripeItem;
    }

    private ?StripeSubscriptionItem $periodItem = null;

    private function userWithSubscription(?CarbonInterface $createdAt = null, string $country = 'HU'): User
    {
        // A megfelelőségi kapu a HU kérés-országhoz igazodik; a joghatóságot a default_country_code adja.
        $user = User::factory()->compliant('HU')->create(['stripe_id' => 'cus_withdraw', 'default_country_code' => $country]);
        $subscription = $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_withdraw_1',
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
        $subscription->forceFill(['created_at' => $createdAt ?? now()->subDays(3)])->save();

        return $user;
    }

    private function issuedInvoiceFor(User $user, int $amount = 3500): Invoice
    {
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice(
            $billingAccount,
            (string) Str::uuid(),
            [new InvoiceItemData('Előfizetés', 1, 'db', $amount, 'gross', new TaxData('27%'))],
            InvoicePaymentMethod::Card,
            stripePaymentIntentId: 'pi_withdraw_1',
            stripeSubscriptionId: 'sub_withdraw_1',
        );

        return $service->issueInvoice($invoice)->fresh();
    }

    /**
     * @return array{subscriptions: MockInterface, refunds: MockInterface}
     */
    private function fakeStripe(bool $cancelFails = false, bool $refundFails = false): array
    {
        $subscriptions = Mockery::mock();
        $expectation = $subscriptions->shouldReceive('cancel')->with('sub_withdraw_1', ['prorate' => false]);

        if ($cancelFails) {
            $expectation->andThrow(new ApiConnectionException('timeout'));
        } else {
            $expectation->andReturn((object) []);
        }

        $refunds = Mockery::spy();
        $refundExpectation = $refunds->shouldReceive('create');

        if ($refundFails) {
            $refundExpectation->andThrow(new ApiConnectionException('card network down'));
        } else {
            $refundExpectation->andReturn(StripeRefund::constructFrom(['id' => 're_withdraw_1']));
        }

        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $stripe->refunds = $refunds;

        if ($this->periodItem !== null) {
            $stripe->subscriptionItems = Mockery::spy();
            $stripe->subscriptionItems->shouldReceive('retrieve')->andReturn($this->periodItem);
        }
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return ['subscriptions' => $subscriptions, 'refunds' => $refunds];
    }

    public function test_the_subscription_page_shows_the_withdraw_button_within_the_period_only(): void
    {
        $fresh = $this->userWithSubscription(now()->subDays(3));
        $this->actingAs($fresh)->get(route('subscription.index'))
            ->assertOk()
            ->assertSee(route('subscription.withdrawal.show'), false)
            ->assertSee(__('subscription.withdrawal_button'));
    }

    public function test_the_button_is_hidden_after_the_fourteen_days(): void
    {
        $user = $this->userWithSubscription(now()->subDays(15));

        $this->actingAs($user)->get(route('subscription.index'))
            ->assertOk()
            ->assertDontSee(route('subscription.withdrawal.show'), false);
    }

    public function test_the_button_and_page_are_not_available_without_a_statutory_right(): void
    {
        $user = $this->userWithSubscription(now()->subDays(3), 'US');

        $this->actingAs($user)->get(route('subscription.index'))
            ->assertOk()
            ->assertDontSee(route('subscription.withdrawal.show'), false);
        $this->actingAs($user)->get(route('subscription.withdrawal.show'))
            ->assertRedirect(route('subscription.index'));
        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertRedirect(route('subscription.index'));

        $this->assertSame(0, WithdrawalRequest::count());
    }

    public function test_the_confirmation_page_promises_the_full_refund_without_a_recorded_immediate_performance_request(): void
    {
        $user = $this->userWithSubscription();

        $this->actingAs($user)->get(route('subscription.withdrawal.show'))
            ->assertOk()
            ->assertSee(__('subscription.withdrawal_effect_ends'))
            ->assertSee(__('subscription.withdrawal_effect_refund'))
            ->assertDontSee(__('subscription.withdrawal_effect_refund_prorated'))
            ->assertSee(route('subscription.withdrawal.store'), false);
    }

    public function test_the_confirmation_page_promises_the_prorated_refund_with_a_recorded_immediate_performance_request(): void
    {
        $user = $this->userWithSubscription();
        $this->recordImmediatePerformanceRequest($user);

        $this->actingAs($user)->get(route('subscription.withdrawal.show'))
            ->assertOk()
            ->assertSee(__('subscription.withdrawal_effect_refund_prorated'))
            ->assertDontSee(__('subscription.withdrawal_effect_refund'));
    }

    public function test_the_confirmation_page_does_not_promise_an_instant_refund_to_a_repeat_customer(): void
    {
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'ismetlodo@example.com');
        $user = $this->userWithSubscription();
        $user->forceFill(['email' => 'ismetlodo@example.com'])->save();

        $this->actingAs($user)->get(route('subscription.withdrawal.show'))
            ->assertOk()
            ->assertSee(__('subscription.withdrawal_effect_refund_manual'));
    }

    public function test_submitting_without_a_recorded_request_refunds_the_full_amount_immediately_and_closes_the_request(): void
    {
        Notification::fake();
        Bus::fake([CancelInvoiceJob::class]);
        config(['mail.error_addresses' => ['ops@example.test']]);
        $user = $this->userWithSubscription();
        $invoice = $this->issuedInvoiceFor($user, 3500);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('success', __('subscription.withdrawal_received_refunded'));

        $request = WithdrawalRequest::sole();
        $this->assertSame(WithdrawalRequestStatus::Refunded, $request->status);
        $this->assertNull($request->handled_by);
        $this->assertNotNull($request->handled_at);
        $this->assertFalse($user->fresh()->subscription('default')->valid());

        $stripe['refunds']->shouldHaveReceived('create')->once()->with(
            ['payment_intent' => 'pi_withdraw_1', 'amount' => 3500],
            ['idempotency_key' => 'withdrawal_refund:'.$request->id.':'.$invoice->id],
        );
        Bus::assertDispatched(CancelInvoiceJob::class);
        $refund = Refund::sole();
        $this->assertSame(RefundReason::StatutoryWithdrawal, $refund->reason);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $refund->rule_code);
        $this->assertSame(3500, $refund->amount);
        Notification::assertSentTo($user, WithdrawalReceivedNotification::class, fn ($n) => $n->withdrawalRequest->status === WithdrawalRequestStatus::Refunded);
        Notification::assertSentOnDemand(WithdrawalRequestedAdminNotification::class);
    }

    public function test_submitting_with_a_recorded_request_refunds_only_the_unused_part_of_the_period(): void
    {
        $this->freezeTime();
        Notification::fake();
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $user = $this->userWithSubscription();
        $this->recordImmediatePerformanceRequest($user);
        $this->withBillingPeriod($user, daysElapsed: 3, daysTotal: 30);
        // Az első számla az időszak kezdetekor készült (a checkout webhookja után).
        $this->issuedInvoiceFor($user, 3500)->forceFill(['created_at' => now()->subDays(3)])->save();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertSessionHas('success', __('subscription.withdrawal_received_refunded'));

        // 27 a 30 napból maradt: 3500 * 27/30 = 3150
        $stripe['refunds']->shouldHaveReceived('create')->once()->with(
            ['payment_intent' => 'pi_withdraw_1', 'amount' => 3150],
            Mockery::any(),
        );
        $refund = Refund::sole();
        $this->assertSame(3150, $refund->amount);
        $this->assertSame(RefundRuleCode::EuWithdrawal14d, $refund->rule_code);
        $this->assertTrue($refund->metadata['immediate_performance_acknowledged']);
        $this->assertSame(WithdrawalRequestStatus::Refunded, WithdrawalRequest::sole()->status);
        Bus::assertDispatched(CreatePartialCreditNoteJob::class);
        Bus::assertNotDispatched(CancelInvoiceJob::class);
    }

    public function test_a_recorded_request_with_an_unknown_billing_period_waits_for_the_admin(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription();
        $this->recordImmediatePerformanceRequest($user);
        // Nincs előfizetési tétel, így az időszak (és az arány) ismeretlen.
        $this->issuedInvoiceFor($user);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertSessionHas('success', __('subscription.withdrawal_received'));

        $request = WithdrawalRequest::sole();
        $this->assertSame(WithdrawalRequestStatus::Pending, $request->status);
        $this->assertStringContainsString('arányos összeg nem számolható', $request->note);
        $stripe['refunds']->shouldNotHaveReceived('create');
    }

    public function test_nothing_is_refunded_when_the_whole_period_was_already_used(): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = $this->userWithSubscription();
        $this->recordImmediatePerformanceRequest($user);
        // A 30 napos időszak teljes egészében lejárt (a lekérés még a határidőn belül van).
        $this->withBillingPeriod($user, daysElapsed: 40, daysTotal: 30);
        $this->issuedInvoiceFor($user);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'));

        $stripe['refunds']->shouldNotHaveReceived('create');
        $this->assertSame(WithdrawalRequestStatus::Closed, WithdrawalRequest::sole()->status);
        $this->assertSame(0, Refund::count());
    }

    public function test_a_repeat_customer_is_not_refunded_automatically_and_waits_for_the_admin(): void
    {
        Notification::fake();
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'ismetlodo@example.com');
        $user = $this->userWithSubscription();
        $user->forceFill(['email' => 'ismetlodo@example.com'])->save();
        $this->issuedInvoiceFor($user);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertSessionHas('success', __('subscription.withdrawal_received'));

        $this->assertSame(WithdrawalRequestStatus::Pending, WithdrawalRequest::sole()->status);
        $stripe['refunds']->shouldNotHaveReceived('create');
        $this->assertFalse($user->fresh()->subscription('default')->valid());
        $this->assertSame(0, Refund::count());
    }

    public function test_the_automatic_refund_can_be_switched_off(): void
    {
        Notification::fake();
        config(['withdrawal.auto_refund' => false]);
        $user = $this->userWithSubscription();
        $this->issuedInvoiceFor($user);
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))->assertSessionHas('success', __('subscription.withdrawal_received'));

        $this->assertSame(WithdrawalRequestStatus::Pending, WithdrawalRequest::sole()->status);
        $stripe['refunds']->shouldNotHaveReceived('create');
    }

    public function test_a_stripe_refund_failure_keeps_the_request_pending_with_a_note(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription();
        $this->issuedInvoiceFor($user);
        $this->fakeStripe(refundFails: true);

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertSessionHas('success', __('subscription.withdrawal_received'));

        $request = WithdrawalRequest::sole();
        $this->assertSame(WithdrawalRequestStatus::Pending, $request->status);
        $this->assertStringContainsString('nem sikerült', $request->note);
        $this->assertSame(0, Refund::count());
    }

    public function test_without_a_refundable_invoice_the_request_waits_for_the_admin(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))->assertSessionHas('success');

        $request = WithdrawalRequest::sole();
        $this->assertSame(WithdrawalRequestStatus::Pending, $request->status);
        $this->assertStringContainsString('Nincs visszatéríthető számla', $request->note);
        $stripe['refunds']->shouldNotHaveReceived('create');
    }

    public function test_a_stripe_cancel_failure_keeps_the_declaration_and_still_refunds(): void
    {
        Notification::fake();
        Queue::fake([CancelSubscriptionJob::class]);
        $user = $this->userWithSubscription();
        $this->issuedInvoiceFor($user);
        $this->fakeStripe(cancelFails: true);

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))->assertSessionHas('success');

        $request = WithdrawalRequest::sole();
        $this->assertSame(WithdrawalRequestStatus::Refunded, $request->status);
        $this->assertSame(1, Refund::count());
    }

    /**
     * Az elállás után elhasalt lemondást a háttérben újrapróbáljuk - korábban
     * csak egy admin-megjegyzés jelezte, és az előfizetés addig újra terhelt.
     */
    public function test_a_failed_cancellation_after_the_withdrawal_is_retried_in_the_background(): void
    {
        Notification::fake();
        Queue::fake([CancelSubscriptionJob::class]);
        $user = $this->userWithSubscription();
        $this->issuedInvoiceFor($user);
        $this->fakeStripe(cancelFails: true);

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))->assertSessionHas('success');

        Queue::assertPushed(CancelSubscriptionJob::class, fn (CancelSubscriptionJob $job) => $job->subscriptionId === $user->subscription('default')->id);
    }

    public function test_a_second_submission_is_rejected_and_nothing_is_duplicated(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription();
        WithdrawalRequest::factory()->create(['user_id' => $user->id, 'stripe_subscription_id' => 'sub_withdraw_1']);

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('info', __('subscription.withdrawal_not_available'));

        $this->assertSame(1, WithdrawalRequest::count());
        Notification::assertNothingSent();
    }

    /**
     * Két egyidejű beküldés mindegyike átjut a jogosultság-ellenőrzésen: a
     * második INSERT a unique megszorításon bukik el, és a már rögzített
     * nyilatkozatot kapja vissza - második visszautalás és értesítés nélkül.
     */
    public function test_a_concurrent_second_submission_returns_the_first_request_without_refunding_again(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription();
        $this->issuedInvoiceFor($user);
        $stripe = $this->fakeStripe();
        $existing = WithdrawalRequest::factory()->create(['user_id' => $user->id, 'stripe_subscription_id' => 'sub_withdraw_1']);

        $request = $this->app->make(WithdrawalRequestService::class)->submit($user, $user->subscription('default'));

        $this->assertTrue($request->is($existing));
        $this->assertSame(1, WithdrawalRequest::count());
        $stripe['refunds']->shouldNotHaveReceived('create');
        $this->assertSame(0, Refund::count());
        Notification::assertNothingSent();
    }

    public function test_a_submission_after_the_period_is_rejected_without_touching_stripe(): void
    {
        Notification::fake();
        $user = $this->userWithSubscription(now()->subDays(15));

        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('info', __('subscription.withdrawal_not_available'));

        $this->assertSame(0, WithdrawalRequest::count());
        $this->assertTrue($user->fresh()->subscription('default')->valid());
    }

    public function test_a_user_without_a_subscription_cannot_withdraw(): void
    {
        $this->actingAs(User::factory()->compliant()->create(['default_country_code' => 'HU']))->get(route('subscription.withdrawal.show'))
            ->assertRedirect(route('subscription.index'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('subscription.withdrawal.show'))->assertRedirect(route('login'));
        $this->post(route('subscription.withdrawal.store'))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_the_status_of_the_latest_declaration(): void
    {
        $user = User::factory()->compliant()->create(['default_country_code' => 'HU']);
        WithdrawalRequest::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('subscription.index'))
            ->assertOk()
            ->assertSee('feldolgozzuk');
    }

    public function test_the_confirmation_email_has_a_refunded_and_a_pending_variant(): void
    {
        $pending = WithdrawalRequest::factory()->create(['plan_label' => 'Premium']);
        $refunded = WithdrawalRequest::factory()->create(['plan_label' => 'Premium', 'status' => WithdrawalRequestStatus::Refunded]);

        $pendingHtml = (string) (new WithdrawalReceivedNotification($pending))->toMail($pending->user)->render();
        $refundedHtml = (string) (new WithdrawalReceivedNotification($refunded))->toMail($refunded->user)->render();

        $this->assertStringContainsString('Premium', $pendingHtml);
        $this->assertStringContainsString(__('mail-notifications.withdrawal_received.outro'), $pendingHtml);
        $this->assertStringContainsString(__('mail-notifications.withdrawal_received.outro_refunded'), $refundedHtml);
    }

    public function test_the_account_delete_modal_links_to_the_withdrawal_page_within_the_period(): void
    {
        $user = $this->userWithSubscription();

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee(route('subscription.withdrawal.show'), false);
    }

    public function test_the_account_delete_modal_does_not_offer_withdrawal_without_a_statutory_right(): void
    {
        $user = $this->userWithSubscription(now()->subDays(3), 'US');

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertDontSee(route('subscription.withdrawal.show'), false);
    }
}
