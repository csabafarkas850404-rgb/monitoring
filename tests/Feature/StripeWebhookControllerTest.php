<?php

namespace Tests\Feature;

use App\DTOs\BillingAddressData;
use App\Enums\AbuseSignalKind;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Enums\SubscriptionPlan;
use App\Jobs\CreatePendingInvoiceJob;
use App\Jobs\DocumentExternalRefundsJob;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\Refund;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Models\UserAbuseSignal;
use App\Notifications\ImmediatePerformanceConfirmationNotification;
use App\Notifications\PaymentFailedNotification;
use App\Services\AbuseBlocklistService;
use App\Services\PaymentRecordService;
use App\Support\OpenCheckoutSession;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Events\WebhookReceived;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Stripe\Charge;
use Stripe\Collection as StripeCollection;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Tests\TestCase;

class StripeWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cashier.webhook.secret' => 'whsec_test_secret']);
    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    private function postWebhook(array $payload, bool $validSignature = true): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();
        $secret = config('cashier.webhook.secret');
        $signature = $validSignature
            ? hash_hmac('sha256', "{$timestamp}.{$body}", $secret)
            : 'invalid';

        return $this->call(
            'POST',
            '/stripe/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_Stripe-Signature' => "t={$timestamp},v1={$signature}",
            ],
            $body,
        );
    }

    public function test_charge_succeeded_stores_the_card_fingerprint_as_a_hashed_signal(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_fp_test']);

        $this->postWebhook($this->chargeSucceededPayload('cus_fp_test', 'fp_card_abc'))->assertOk();

        $signal = UserAbuseSignal::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(AbuseSignalKind::Card, $signal->kind);
        $this->assertSame(AbuseBlocklistService::hash(AbuseSignalKind::Card, 'fp_card_abc'), $signal->value_hash);
        $this->assertNull($user->fresh()->restricted_at);
    }

    public function test_charge_succeeded_with_a_banned_card_restricts_the_user(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Card, 'fp_banned');
        $user = User::factory()->create(['stripe_id' => 'cus_fp_banned']);

        $this->postWebhook($this->chargeSucceededPayload('cus_fp_banned', 'fp_banned'))->assertOk();

        $this->assertNotNull($user->fresh()->restricted_at);
    }

    public function test_charge_succeeded_without_card_details_or_known_user_is_ignored(): void
    {
        User::factory()->create(['stripe_id' => 'cus_no_card']);

        $this->postWebhook($this->chargeSucceededPayload('cus_no_card', null))->assertOk();
        $this->postWebhook($this->chargeSucceededPayload('cus_unknown', 'fp_x'))->assertOk();

        $this->assertSame(0, UserAbuseSignal::count());
    }

    private function chargeSucceededPayload(string $customerId, ?string $fingerprint): array
    {
        return [
            'id' => 'evt_'.uniqid(),
            'type' => 'charge.succeeded',
            'data' => ['object' => [
                'id' => 'ch_'.uniqid(),
                'customer' => $customerId,
                'payment_method_details' => $fingerprint === null ? ['type' => 'link'] : ['type' => 'card', 'card' => ['fingerprint' => $fingerprint]],
            ]],
        ];
    }

    public function test_a_request_with_an_invalid_signature_is_rejected(): void
    {
        $response = $this->postWebhook(['type' => 'checkout.session.completed', 'data' => ['object' => []]], validSignature: false);

        $response->assertStatus(403);
    }

    /**
     * A webhook szerver-szerver hívás - nem nyit (és nem ír a Redisbe)
     * sessiont, lásd routes/web.php.
     */
    public function test_a_webhook_does_not_start_a_session(): void
    {
        $response = $this->postWebhook(['type' => 'unhandled.test.event', 'data' => ['object' => []]]);

        $response->assertOk();
        $response->assertCookieMissing(config('session.cookie'));
    }

    public function test_checkout_session_completed_without_metadata_is_a_no_op(): void
    {
        $response = $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_1', 'customer' => null]],
        ]);

        $response->assertOk();
    }

    public function test_checkout_session_completed_marks_the_pending_payment_record_as_succeeded(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 0,
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ]);

        $response->assertOk();

        $updated = app(PaymentRecordService::class)->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
        $this->assertSame('cs_1', $updated->stripe_checkout_session_id);
    }

    private function completedCheckoutPayload(User $user, string $paymentRecordId): array
    {
        return [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_1',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => 'sub_1',
                'amount_total' => 0,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $paymentRecordId],
            ]],
        ];
    }

    public function test_checkout_session_completed_confirms_the_recorded_immediate_performance_request_by_email_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, [
            'immediate_performance_acknowledged_at' => now()->toIso8601String(),
            'immediate_performance_plan' => 'Standard',
        ]);

        $this->postWebhook($this->completedCheckoutPayload($user, $record->id))->assertOk();
        // A Stripe újraküldheti a webhookot: második levél nem megy.
        $this->postWebhook($this->completedCheckoutPayload($user, $record->id))->assertOk();

        Notification::assertSentToTimes($user, ImmediatePerformanceConfirmationNotification::class, 1);
        Notification::assertSentTo($user, ImmediatePerformanceConfirmationNotification::class, fn ($n) => $n->planLabel === 'Standard');
    }

    public function test_checkout_session_completed_sends_no_confirmation_without_a_recorded_request(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);

        $this->postWebhook($this->completedCheckoutPayload($user, $record->id))->assertOk();

        Notification::assertNothingSent();
    }

    public function test_the_immediate_performance_confirmation_email_quotes_the_statement_and_the_withdrawal_deadline(): void
    {
        $user = User::factory()->create(['name' => 'Teszt Elek']);
        $acknowledgedAt = now()->setDate(2026, 10, 28)->setTime(14, 5);

        $html = (string) (new ImmediatePerformanceConfirmationNotification('Standard', $acknowledgedAt))->toMail($user)->render();

        $this->assertStringContainsString(__('payment.checkout.consent_checkbox', ['days' => 14]), $html);
        $this->assertStringContainsString('Standard', $html);
        $this->assertStringContainsString('2026.10.28. 14:05', $html);
        $this->assertStringContainsString('2026.11.11.', $html);
        $this->assertStringContainsString(route('subscription.index'), $html);
    }

    public function test_checkout_session_completed_queues_an_invoice_when_billing_details_are_complete(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'created' => 1_790_000_100,
            'data' => ['object' => [
                'id' => 'cs_2',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        // A tényleges Invoice-létrehozás (és a CreateInvoiceJob dispatch-elése)
        // már a CreatePendingInvoiceJob-ban történik (lásd ott a docblockot,
        // miért nem szinkron a webhook-kezelőben) - ezt a lépést a
        // CreatePendingInvoiceJobTest fedi le.
        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            // A teljesítési dátum a fizetés (az esemény) ideje, nem a későbbi kiállításé.
            fn (CreatePendingInvoiceJob $job) => $job->userId === $user->id && $job->amount === 2000 && $job->paidAt?->getTimestamp() === 1_790_000_100,
        );
    }

    /**
     * Ha a Checkout Session-ön be volt kapcsolva a Stripe Tax (lásd
     * PaymentController::taxCheckoutOptions()), a session payload
     * amount_total/total_details.amount_tax mezőiből kell a valódi
     * áfakulcsot levezetni, NEM a config('invoicing.default_vat_rate')
     * hardcode-olt értékére esni - lásd
     * VatRateResolver::fromStripeAmounts().
     */
    public function test_checkout_session_completed_derives_the_real_vat_rate_from_stripe_tax(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_1',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2380,
                'amount_subtotal' => 2000,
                'automatic_tax' => ['enabled' => true, 'status' => 'complete'],
                'total_details' => ['amount_tax' => 380],
                'currency' => 'eur',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === '19%',
        );
    }

    /**
     * Ha nincs Stripe Tax adat a payloadban (mert automatic_tax nem volt
     * bekapcsolva), a job vatRate-je null marad - a CreatePendingInvoiceJob
     * ilyenkor a config alapértelmezettjére esik vissza, változatlanul,
     * ahogy eddig is tette.
     */
    public function test_checkout_session_completed_leaves_vat_rate_null_without_stripe_tax_data(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_2',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === null,
        );
    }

    /**
     * Egy amerikai state sales tax jellemzően TÖRT kulcsa (itt: 8,25%) nem
     * egész szám - a Billingo API Vat enumja ezt nem ismeri (lásd
     * vendor/deviddev/billingo-api-v3-php-sdk Vat modellje: csak 0-27
     * közötti EGÉSZ %-ok, plusz 2 speciális EU-s törtérték), ezért a
     * VatRateResolver::fromStripeAmounts()-nak null-t kell adnia (ne küldjön a Billingónak
     * egy garantáltan érvénytelen kódot), NEM egy kerekített hibás értéket.
     */
    public function test_checkout_session_completed_falls_back_to_null_for_a_fractional_us_sales_tax_rate(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Test LLC',
            'billing_address' => new BillingAddressData('US', '90001', 'Los Angeles', '1 Test St.'),
        ]);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_3',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2165,
                'amount_subtotal' => 2000,
                'automatic_tax' => ['enabled' => true, 'status' => 'complete'],
                'total_details' => ['amount_tax' => 165], // 8,25%
                'currency' => 'usd',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === null,
        );
    }

    /**
     * Bruttó (adót tartalmazó) árnál az amount_subtotal az adót is
     * tartalmazza - korábban ebből 25%-os kulcsnál 20% jött ki.
     */
    public function test_checkout_session_completed_derives_the_rate_of_a_tax_inclusive_price(): void
    {
        Queue::fake();

        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_inclusive',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2500,
                'amount_subtotal' => 2500,
                'automatic_tax' => ['enabled' => true, 'status' => 'complete'],
                'total_details' => ['amount_tax' => 500],
                'currency' => 'eur',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === '25%',
        );
    }

    /**
     * Stripe Tax nélkül is jön total_details.amount_tax (0) - ebből nem
     * lehet "0%"-os számla.
     */
    public function test_checkout_session_completed_ignores_the_zero_tax_of_a_session_without_stripe_tax(): void
    {
        Queue::fake();

        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_off',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2000,
                'amount_subtotal' => 2000,
                'automatic_tax' => ['enabled' => false],
                'total_details' => ['amount_tax' => 0],
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === null,
        );
    }

    /**
     * Hiányos vevőcímnél a Stripe Tax nem zárja le a számítást, és adó
     * nélkül terhel - a 0 adóból nem lehet "0%"-os számla.
     */
    public function test_checkout_session_completed_ignores_the_zero_tax_of_an_incomplete_stripe_tax_calculation(): void
    {
        Queue::fake();

        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_tax_incomplete',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2000,
                'amount_subtotal' => 2000,
                'automatic_tax' => ['enabled' => true, 'status' => 'requires_location_inputs'],
                'total_details' => ['amount_tax' => 0],
                'currency' => 'eur',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === null,
        );
    }

    /**
     * A checkout indításakor a fizetési rekordba írt ország a számla
     * helybizonyítéka (ip_country).
     */
    public function test_checkout_session_completed_passes_the_country_detected_at_checkout_to_the_invoice(): void
    {
        Queue::fake();

        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME, ['request_country' => 'AT']);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_request_country',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'subscription' => null,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->requestCountry === 'AT',
        );
    }

    public function test_checkout_session_completed_does_not_queue_an_invoice_for_a_zero_amount(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_3',
                'customer' => 'cus_1',
                'subscription' => null,
                'amount_total' => 0,
                'currency' => 'huf',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function delayedPaymentCheckoutPayload(string $type, User $user, string $paymentRecordId, string $paymentStatus): array
    {
        return [
            'type' => $type,
            'data' => ['object' => [
                'id' => 'cs_delayed',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_delayed',
                'subscription' => null,
                'payment_status' => $paymentStatus,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $paymentRecordId],
            ]],
        ];
    }

    private function userWithCompleteBillingDetails(): User
    {
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        return $user;
    }

    /**
     * Késleltetett fizetési módnál (pl. SEPA) a checkout lezárul, de a pénz
     * még nem érkezett meg: nem lehet sikeres a rekord, és számla sem mehet.
     */
    public function test_an_unpaid_completed_checkout_stays_pending_without_an_invoice(): void
    {
        Queue::fake();
        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->postWebhook($this->delayedPaymentCheckoutPayload('checkout.session.completed', $user, $record->id, 'unpaid'))->assertOk();

        $this->assertSame(PaymentRecordService::STATUS_PENDING, DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id])->status);
        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
    }

    public function test_a_succeeded_delayed_payment_marks_the_record_succeeded_and_queues_the_invoice(): void
    {
        Queue::fake();
        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $this->postWebhook($this->delayedPaymentCheckoutPayload('checkout.session.completed', $user, $record->id, 'unpaid'))->assertOk();

        $this->postWebhook($this->delayedPaymentCheckoutPayload('checkout.session.async_payment_succeeded', $user, $record->id, 'paid'))->assertOk();

        $updated = DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id]);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
        $this->assertSame('pi_delayed', $updated->stripe_payment_intent_id);
        Queue::assertPushed(CreatePendingInvoiceJob::class, fn (CreatePendingInvoiceJob $job) => $job->userId === $user->id && $job->amount === 2000);
    }

    public function test_a_failed_delayed_payment_marks_the_pending_record_failed_without_an_invoice(): void
    {
        Queue::fake();
        $user = $this->userWithCompleteBillingDetails();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $this->postWebhook($this->delayedPaymentCheckoutPayload('checkout.session.completed', $user, $record->id, 'unpaid'))->assertOk();

        $this->postWebhook($this->delayedPaymentCheckoutPayload('checkout.session.async_payment_failed', $user, $record->id, 'unpaid'))->assertOk();

        $this->assertSame(PaymentRecordService::STATUS_FAILED, DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id])->status);
        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
    }

    public function test_checkout_session_expired_marks_the_pending_payment_record_as_canceled(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->postWebhook([
            'type' => 'checkout.session.expired',
            'data' => ['object' => [
                'id' => 'cs_expired',
                'customer' => 'cus_1',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ]);

        $response->assertOk();

        $updated = app(PaymentRecordService::class)->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_CANCELED, $updated->status);
    }

    public function test_checkout_session_expired_does_not_overwrite_an_already_succeeded_record(): void
    {
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        app(PaymentRecordService::class)->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED);

        $this->postWebhook([
            'type' => 'checkout.session.expired',
            'data' => ['object' => [
                'id' => 'cs_expired_2',
                'customer' => 'cus_1',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'payment_record_id' => $record->id,
                ],
            ]],
        ])->assertOk();

        $updated = app(PaymentRecordService::class)->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
    }

    public function test_checkout_session_expired_without_metadata_is_a_no_op(): void
    {
        $response = $this->postWebhook([
            'type' => 'checkout.session.expired',
            'data' => ['object' => ['id' => 'cs_expired_3', 'customer' => null]],
        ]);

        $response->assertOk();
    }

    public function test_charge_refunded_logs_a_refund_record(): void
    {
        // A helyesbítő job a Stripe-ot hívná - itt csak a naplózás a tárgy.
        Queue::fake([DocumentExternalRefundsJob::class]);

        $user = User::factory()->create(['stripe_id' => 'cus_1']);

        $response = $this->postWebhook([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_1',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_1',
                'amount_refunded' => 2000,
                'currency' => 'huf',
            ]],
        ]);

        $response->assertOk();

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_REFUND, $records->first()->type);
        $this->assertSame(PaymentRecordService::STATUS_REFUNDED, $records->first()->status);
    }

    private function recordedRefund(string $stripeRefundId, string $status = 'processed'): Refund
    {
        return Refund::create([
            'user_id' => User::factory()->create()->id,
            'stripe_payment_intent_id' => 'pi_failed_refund',
            'provider' => 'stripe',
            'provider_refund_id' => $stripeRefundId,
            'reason' => RefundReason::Goodwill,
            'rule_code' => RefundRuleCode::DefaultGoodwillProrata,
            'amount' => 1500,
            'currency' => 'HUF',
            'status' => $status,
            'requested_at' => now(),
            'processed_at' => now(),
        ]);
    }

    public function test_refund_failed_marks_the_refund_row_failed_and_alerts_once(): void
    {
        Exceptions::fake();
        $refund = $this->recordedRefund('re_failed');
        $payload = ['type' => 'refund.failed', 'data' => ['object' => ['id' => 're_failed', 'status' => 'failed', 'failure_reason' => 'expired_or_canceled_card']]];

        $this->postWebhook($payload)->assertOk();
        // A Stripe újraküldése (más esemény-azonosítóval is) nem riaszt újra.
        $this->postWebhook([...$payload, 'id' => 'evt_other'])->assertOk();

        $refund->refresh();
        $this->assertSame('failed', $refund->status);
        $this->assertSame('expired_or_canceled_card', $refund->metadata['failure_reason']);
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 're_failed') && str_contains($e->getMessage(), 'expired_or_canceled_card'));
    }

    public function test_refund_failed_for_an_unknown_refund_is_a_no_op(): void
    {
        Exceptions::fake();

        $this->postWebhook(['type' => 'refund.failed', 'data' => ['object' => ['id' => 're_unknown']]])->assertOk();

        Exceptions::assertNothingReported();
        $this->assertSame(0, Refund::count());
    }

    public function test_subscription_deleted_looks_up_the_stripe_customer_once(): void
    {
        User::factory()->create(['stripe_id' => 'cus_once']);
        $customerLookups = 0;
        DB::listen(function (QueryExecuted $query) use (&$customerLookups): void {
            if (preg_match('/from .users. where .stripe_id. = \?/', $query->sql)) {
                $customerLookups++;
            }
        });

        $this->postWebhook([
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_once', 'customer' => 'cus_once']],
        ])->assertOk();

        $this->assertSame(1, $customerLookups);
    }

    public function test_charge_refunded_does_not_duplicate_a_refund_already_logged_by_the_controller(): void
    {
        // A helyesbítő job a Stripe-ot hívná - itt csak a naplózás a tárgy.
        Queue::fake([DocumentExternalRefundsJob::class]);

        $user = User::factory()->create(['stripe_id' => 'cus_1']);
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_REFUND, PaymentRecordService::STATUS_REFUNDED, [
            'stripe_payment_intent_id' => 'pi_2',
            'amount' => 1500,
        ]);

        $this->postWebhook([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_2',
                'customer' => 'cus_1',
                'payment_intent' => 'pi_2',
                'amount_refunded' => 1500,
                'currency' => 'huf',
            ]],
        ])->assertOk();

        $this->assertCount(1, app(PaymentRecordService::class)->getForUser($user->id));
    }

    public function test_charge_refunded_without_a_matching_user_is_a_no_op(): void
    {
        $response = $this->postWebhook([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_3',
                'customer' => 'cus_unknown',
                'payment_intent' => 'pi_3',
                'amount_refunded' => 2000,
                'currency' => 'huf',
            ]],
        ]);

        $response->assertOk();
    }

    /**
     * A Dispute payloadból hiányzik a `customer` mező, ezért a controller egy
     * plusz Stripe API hívással (Cashier::stripe()->charges->retrieve())
     * azonosítja a usert - ezt a containerből kért StripeClient dublőre
     * szolgálja ki (ugyanaz a minta, mint SubscriptionControllerTest::fakeStripe()).
     */
    private function fakeStripeCharge(string $chargeId, string $customerId): void
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->charges = Mockery::mock();
        $stripe->charges->shouldReceive('retrieve')->with($chargeId)->andReturn(Charge::constructFrom(['id' => $chargeId, 'customer' => $customerId]));

        $this->app->bind(StripeClient::class, fn () => $stripe);
    }

    public function test_charge_dispute_created_logs_a_disputed_record_for_the_charges_customer(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_1']);
        $this->fakeStripeCharge('ch_1', 'cus_1');

        $response = $this->postWebhook([
            'type' => 'charge.dispute.created',
            'data' => ['object' => [
                'id' => 'dp_1',
                'charge' => 'ch_1',
                'payment_intent' => 'pi_1',
                'amount' => 2990,
                'currency' => 'huf',
                'status' => 'warning_needs_response',
            ]],
        ]);

        $response->assertOk();

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_DISPUTE, $records->first()->type);
        $this->assertSame(PaymentRecordService::STATUS_DISPUTED, $records->first()->status);
        $this->assertSame('dp_1', $records->first()->stripe_dispute_id);
        $this->assertSame('pi_1', $records->first()->stripe_payment_intent_id);
        $this->assertSame(2990, (int) $records->first()->amount);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function disputeOutcomes(): array
    {
        return [
            'won: the money stays with us' => ['won', PaymentRecordService::STATUS_SUCCEEDED],
            'lost: the money is gone' => ['lost', PaymentRecordService::STATUS_REFUNDED],
        ];
    }

    #[DataProvider('disputeOutcomes')]
    public function test_charge_dispute_closed_logs_the_outcome_of_the_dispute(string $disputeStatus, string $expectedRecordStatus): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_1']);
        $this->fakeStripeCharge('ch_1', 'cus_1');

        $response = $this->postWebhook([
            'type' => 'charge.dispute.closed',
            'data' => ['object' => [
                'id' => 'dp_1',
                'charge' => 'ch_1',
                'payment_intent' => 'pi_1',
                'amount' => 2990,
                'currency' => 'huf',
                'status' => $disputeStatus,
            ]],
        ]);

        $response->assertOk();

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_DISPUTE, $records->first()->type);
        $this->assertSame($expectedRecordStatus, $records->first()->status);
        $this->assertSame($disputeStatus, $records->first()->dispute_outcome);
    }

    public function test_charge_dispute_created_without_a_charge_id_is_a_no_op(): void
    {
        $response = $this->postWebhook([
            'type' => 'charge.dispute.created',
            'data' => ['object' => ['id' => 'dp_1']],
        ]);

        $response->assertOk();
    }

    public function test_charge_dispute_closed_without_a_charge_id_is_a_no_op(): void
    {
        $response = $this->postWebhook([
            'type' => 'charge.dispute.closed',
            'data' => ['object' => ['id' => 'dp_2']],
        ]);

        $response->assertOk();
    }

    /**
     * Ugyanaz a levezetés, mint a checkout.session.completed ágon, csak a
     * Stripe Invoice objektum total_excluding_tax/total_taxes mezőiből
     * (a basil API-verzió óta nincs "tax" mező; megújuló
     * előfizetés, automatic_tax bekapcsolva a subscription-ön - lásd
     * PaymentController::taxCheckoutOptions() docblockja arról, hogy ez a
     * checkout-kor bekapcsolva marad a jövőbeli megújító számlákra is).
     */
    public function test_invoice_payment_succeeded_derives_the_real_vat_rate_for_a_subscription_renewal(): void
    {
        Queue::fake();

        $user = User::factory()->create(['stripe_id' => 'cus_renewal']);
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('AU', '2000', 'Sydney', 'Test St 1.'),
        ]);

        $this->fakeStripeInvoicePayments(['in_1' => 'pi_renewal']);

        $this->postWebhook([
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => [
                'id' => 'in_1',
                'customer' => 'cus_renewal',
                'billing_reason' => 'subscription_cycle',
                'amount_paid' => 2200,
                'subtotal' => 2000,
                'total_excluding_tax' => 2000,
                'automatic_tax' => ['enabled' => true, 'status' => 'complete'],
                'total_taxes' => [['amount' => 150], ['amount' => 50]],
                'currency' => 'aud',
                'parent' => ['subscription_details' => ['subscription' => 'sub_renewal']],
            ]],
        ])->assertOk();

        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->vatRate === '10%',
        );
    }

    /**
     * A Dashboardon kézzel kiállított és beszedett Stripe-számla (manual):
     * számla nem készül, de fizetési rekord igen (így a napi egyeztetés
     * számla nélküli fizetésként jelzi), és azonnali hibajelzés megy.
     */
    public function test_a_paid_stripe_invoice_outside_our_flows_is_recorded_and_reported_without_an_invoice(): void
    {
        Queue::fake();
        Exceptions::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_manual']);
        $this->fakeStripeInvoicePayments(['in_manual' => 'pi_manual']);

        $this->postWebhook([
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => [
                'id' => 'in_manual',
                'customer' => 'cus_manual',
                'billing_reason' => 'manual',
                'amount_paid' => 5000,
                'currency' => 'huf',
                'created' => 1_790_000_000,
            ]],
        ])->assertOk();

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertSame(PaymentRecordService::TYPE_ONE_TIME, $record->type);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $record->status);
        $this->assertSame('pi_manual', $record->stripe_payment_intent_id);
        $this->assertSame('manual', $record->stripe_billing_reason);
        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'in_manual'));
    }

    /**
     * Az első előfizetés-számlát a checkout.session.completed számlázza - az
     * invoice.payment_succeeded párja nem jelez és nem ír rekordot.
     */
    public function test_the_first_subscription_invoice_is_left_to_the_checkout_handler(): void
    {
        Queue::fake();
        Exceptions::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_first']);

        $this->postWebhook([
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => [
                'id' => 'in_first',
                'customer' => 'cus_first',
                'billing_reason' => 'subscription_create',
                'amount_paid' => 5000,
                'currency' => 'huf',
                'created' => 1_790_000_000,
            ]],
        ])->assertOk();

        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));
        Exceptions::assertNothingReported();
    }

    /**
     * Az Invoice objektumon (API 2025-03-31.basil óta) nincs payment_intent: a
     * kifizetést az InvoicePayment lista adja (invoicePayments->all()).
     *
     * @param  array<string, string|null>  $paymentIntentsByInvoice  Stripe-számla => a kifizető PaymentIntent (null: nincs kifizetés)
     */
    private function fakeStripeInvoicePayments(array $paymentIntentsByInvoice): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->invoicePayments = Mockery::mock();

        foreach ($paymentIntentsByInvoice as $invoiceId => $paymentIntentId) {
            $stripe->invoicePayments->shouldReceive('all')->with(['invoice' => $invoiceId, 'status' => 'paid'])->andReturn(StripeCollection::constructFrom([
                'object' => 'list',
                'data' => $paymentIntentId === null ? [] : [[
                    'id' => 'inpay_'.$invoiceId,
                    'object' => 'invoice_payment',
                    'status' => 'paid',
                    'payment' => ['type' => 'payment_intent', 'payment_intent' => $paymentIntentId],
                ]],
            ]));
        }

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    /**
     * Valósághű subscription módú Checkout Session: a payment_intent null, a
     * kifizetést az első számla hordozza. Korábban a rekordra és a számlára
     * nem került PaymentIntent, így az előfizetéses számlák nem voltak
     * visszatéríthetők (elállás, admin visszatérítés) és helyesbíthetők.
     */
    public function test_a_subscription_checkout_takes_the_payment_intent_from_its_first_invoice(): void
    {
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_sub']);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        $this->fakeStripeInvoicePayments(['in_first' => 'pi_first']);

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_sub',
                'mode' => 'subscription',
                'customer' => 'cus_sub',
                'payment_intent' => null,
                'invoice' => 'in_first',
                'subscription' => 'sub_first',
                'payment_status' => 'paid',
                'amount_total' => 499000,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id, 'subscription_type' => 'default'],
            ]],
        ])->assertOk();

        $updated = DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id]);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
        $this->assertSame('pi_first', $updated->stripe_payment_intent_id);
        $this->assertSame('in_first', $updated->stripe_invoice_id);
        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->stripePaymentIntentId === 'pi_first' && $job->stripeSubscriptionId === 'sub_first',
        );
    }

    /**
     * Egy Stripe-hiba a kifizetés lekérdezésekor nem nyelődik el: 500-zal a
     * Stripe újraküldi az eseményt, addig a rekord "pending" marad, és számla
     * sem indul (a PaymentIntent nélküli számla nem lenne visszatéríthető).
     */
    public function test_a_stripe_error_while_looking_up_the_invoice_payment_lets_stripe_retry_the_event(): void
    {
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_sub']);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->invoicePayments = Mockery::mock();
        $stripe->invoicePayments->shouldReceive('all')->andThrow(ApiConnectionException::factory('Stripe nem elérhető.'));
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $this->postWebhook([
            'id' => 'evt_lookup_retry',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_sub',
                'customer' => 'cus_sub',
                'payment_intent' => null,
                'invoice' => 'in_first',
                'subscription' => 'sub_first',
                'amount_total' => 499000,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id],
            ]],
        ])->assertInternalServerError();

        $this->assertSame(PaymentRecordService::STATUS_PENDING, DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id])->status);
        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
        $this->assertFalse(StripeWebhookEvent::isProcessed('evt_lookup_retry'));
        $this->assertDatabaseMissing('stripe_webhook_events', ['event_id' => 'evt_lookup_retry']);
    }

    /**
     * A csomagváltáskor (swapAndInvoice()) azonnal levont különbözetről is
     * számla készül. Korábban csak a megújítás (subscription_cycle) kapott.
     */
    public function test_a_paid_plan_change_invoice_is_recorded_and_invoiced(): void
    {
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_change', 'locale' => 'de']);
        $this->fakeStripeInvoicePayments(['in_change' => 'pi_change']);

        $this->postWebhook($this->planChangeInvoicePayload('invoice.payment_succeeded', 'cus_change'))->assertOk();

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE, $record->type);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $record->status);
        $this->assertSame(150000, (int) $record->amount);
        $this->assertSame('pi_change', $record->stripe_payment_intent_id);
        $this->assertSame('in_change', $record->stripe_invoice_id);
        Queue::assertPushed(
            CreatePendingInvoiceJob::class,
            fn (CreatePendingInvoiceJob $job) => $job->idempotencyKey === 'stripe_invoice:in_change'
                && $job->amount === 150000
                && $job->stripePaymentIntentId === 'pi_change'
                && $job->description === 'Tarifwechsel'
                // A Stripe-számla kifizetésének ideje - a teljesítési dátum.
                && $job->paidAt?->getTimestamp() === 1_790_000_050,
        );
    }

    /**
     * A PaymentController a váltás rekordját a Stripe-számlához kötve hozza
     * létre (a user azonnali teljesítésre vonatkozó kérésével) - a webhook
     * ugyanebbe a sorba írja a kifizetett összeget, és a később (pl. 3D Secure
     * után) teljesült fizetés visszaigazoló levelét is kiküldi.
     */
    public function test_the_plan_change_payment_completes_the_record_of_the_users_request_instead_of_adding_a_second_one(): void
    {
        Notification::fake();
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_change']);
        app(PaymentRecordService::class)->recordStripeInvoicePayment(
            $user->id,
            'in_change',
            Carbon::createFromTimestamp(1_790_000_000),
            PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
            PaymentRecordService::STATUS_PENDING,
            ['immediate_performance_acknowledged_at' => now()->toIso8601String(), 'immediate_performance_plan' => 'Premium'],
            overwriteStatus: false,
        );
        $this->fakeStripeInvoicePayments(['in_change' => 'pi_change']);

        $this->postWebhook($this->planChangeInvoicePayload('invoice.payment_succeeded', 'cus_change'))->assertOk();

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $record->status);
        $this->assertSame(150000, (int) $record->amount);
        $this->assertSame('Premium', $record->immediate_performance_plan);
        Notification::assertSentToTimes($user, ImmediatePerformanceConfirmationNotification::class, 1);
    }

    /**
     * A csomagváltás különbözetének sikertelen levonása nem megújítás: a user
     * a megerősítő oldalon van, felszólító levél nem megy, és a "pending"
     * rekordja is az marad (a fizetés még teljesülhet).
     */
    public function test_a_failed_plan_change_payment_sends_no_dunning_email_and_keeps_the_request_pending(): void
    {
        Notification::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_change']);
        app(PaymentRecordService::class)->recordStripeInvoicePayment(
            $user->id,
            'in_change',
            Carbon::createFromTimestamp(1_790_000_000),
            PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
            PaymentRecordService::STATUS_PENDING,
        );

        $this->postWebhook($this->planChangeInvoicePayload('invoice.payment_failed', 'cus_change'))->assertOk();

        $record = app(PaymentRecordService::class)->getForUser($user->id)->sole();
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE, $record->type);
        $this->assertSame(PaymentRecordService::STATUS_PENDING, $record->status);
        Notification::assertNotSentTo($user, PaymentFailedNotification::class);
    }

    /**
     * A törlés előtt kifizetett, de csak utána feldolgozott fizetésről is számla
     * jár - korábban a webhook a törölt (soft-deleted) usert nem találta.
     */
    public function test_a_checkout_paid_before_the_account_was_deleted_is_still_invoiced(): void
    {
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_deleted']);
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $user->delete();

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_deleted',
                'customer' => 'cus_deleted',
                'payment_intent' => 'pi_deleted',
                'subscription' => null,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id],
            ]],
        ])->assertOk();

        Queue::assertPushed(CreatePendingInvoiceJob::class, fn (CreatePendingInvoiceJob $job) => $job->userId === $user->id && $job->stripePaymentIntentId === 'pi_deleted');
    }

    public function test_a_renewal_paid_after_the_account_was_deleted_is_still_recorded_and_invoiced(): void
    {
        Queue::fake([CreatePendingInvoiceJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_deleted']);
        $user->delete();
        $this->fakeStripeInvoicePayments(['in_late' => 'pi_late']);

        $this->postWebhook([
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => [
                'id' => 'in_late',
                'created' => 1_790_000_000,
                'customer' => 'cus_deleted',
                'billing_reason' => 'subscription_cycle',
                'amount_paid' => 3500,
                'currency' => 'huf',
                'parent' => ['subscription_details' => ['subscription' => 'sub_late']],
            ]],
        ])->assertOk();

        $this->assertSame('pi_late', app(PaymentRecordService::class)->getForUser($user->id)->sole()->stripe_payment_intent_id);
        Queue::assertPushed(CreatePendingInvoiceJob::class, fn (CreatePendingInvoiceJob $job) => $job->userId === $user->id);
    }

    private function planChangeInvoicePayload(string $type, string $customerId): array
    {
        return [
            'type' => $type,
            'data' => ['object' => [
                'id' => 'in_change',
                'object' => 'invoice',
                'created' => 1_790_000_000,
                'customer' => $customerId,
                'billing_reason' => 'subscription_update',
                'amount_paid' => $type === 'invoice.payment_succeeded' ? 150000 : 0,
                'amount_due' => 150000,
                'currency' => 'huf',
                'status_transitions' => ['paid_at' => $type === 'invoice.payment_succeeded' ? 1_790_000_050 : null],
                'parent' => ['subscription_details' => ['subscription' => 'sub_change']],
            ]],
        ];
    }

    public function test_invoice_payment_failed_logs_a_failed_renewal_for_the_matching_user(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_failed']);

        $this->postWebhook([
            'type' => 'invoice.payment_failed',
            'data' => ['object' => [
                'customer' => 'cus_failed',
                'amount_due' => 3500,
                'currency' => 'huf',
                'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
            ]],
        ])->assertOk();

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::STATUS_FAILED, $records->first()->status);
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL, $records->first()->type);
    }

    public function test_invoice_payment_failed_sends_a_dunning_email(): void
    {
        Notification::fake();

        $user = User::factory()->create(['stripe_id' => 'cus_failed']);

        $this->postWebhook([
            'type' => 'invoice.payment_failed',
            'data' => ['object' => [
                'customer' => 'cus_failed',
                'amount_due' => 3500,
                'currency' => 'huf',
                'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
            ]],
        ])->assertOk();

        Notification::assertSentTo($user, PaymentFailedNotification::class, function (PaymentFailedNotification $notification) {
            return $notification->amountDue === 3500 && $notification->currency === 'huf';
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function invoicePaymentFailedEvent(string $eventId, string $customerId): array
    {
        return [
            'id' => $eventId,
            'type' => 'invoice.payment_failed',
            'data' => ['object' => [
                'customer' => $customerId,
                'amount_due' => 3500,
                'currency' => 'huf',
                'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
            ]],
        ];
    }

    /**
     * A Stripe ugyanazt az eseményt többször is kézbesítheti - a fizetési
     * napló és a felszólító levél csak egyszer keletkezhet.
     */
    public function test_a_redelivered_event_is_processed_only_once(): void
    {
        Notification::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_redelivered']);
        $this->postWebhook($this->invoicePaymentFailedEvent('evt_redelivered', 'cus_redelivered'))->assertOk();

        $this->postWebhook($this->invoicePaymentFailedEvent('evt_redelivered', 'cus_redelivered'))->assertOk();

        $this->assertCount(1, app(PaymentRecordService::class)->getForUser($user->id));
        Notification::assertSentToTimes($user, PaymentFailedNotification::class, 1);
    }

    public function test_distinct_events_of_the_same_type_are_all_processed(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_two_failures']);

        $this->postWebhook($this->invoicePaymentFailedEvent('evt_failure_1', 'cus_two_failures'))->assertOk();
        $this->postWebhook($this->invoicePaymentFailedEvent('evt_failure_2', 'cus_two_failures'))->assertOk();

        $this->assertCount(2, app(PaymentRecordService::class)->getForUser($user->id));
    }

    /**
     * Ha a feldolgozás kivétellel elhasal (a Stripe 5xx-et kap, és később
     * újraküldi), az eseményt nem szabad feldolgozottnak tekinteni.
     */
    public function test_an_event_whose_processing_failed_is_processed_on_the_retry(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_retry']);
        $failures = 1;
        Event::listen(WebhookReceived::class, function () use (&$failures): void {
            if ($failures-- > 0) {
                throw new RuntimeException('Átmeneti hiba');
            }
        });
        $this->postWebhook($this->invoicePaymentFailedEvent('evt_retry', 'cus_retry'))->assertInternalServerError();

        $this->postWebhook($this->invoicePaymentFailedEvent('evt_retry', 'cus_retry'))->assertOk();

        $this->assertCount(1, app(PaymentRecordService::class)->getForUser($user->id));
    }

    /**
     * Ha a folyamat feldolgozás közben leáll (időtúllépés, deploy), nem fut
     * hibakezelés: csak a lejárt zár marad utána. A Stripe újraküldését
     * ekkor is fel kell dolgozni, nem szabad feldolgozottnak tekinteni.
     */
    public function test_an_event_whose_processing_was_killed_is_processed_on_a_retry_after_the_lock_expires(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_killed']);
        $markedProcessedDuringProcessing = null;
        Event::listen(WebhookReceived::class, function () use (&$markedProcessedDuringProcessing): void {
            $markedProcessedDuringProcessing = StripeWebhookEvent::isProcessed('evt_killed');
        });
        StripeWebhookEvent::claim('evt_killed', 300, 'owner-killed');
        $this->travel(6)->minutes();

        $this->postWebhook($this->invoicePaymentFailedEvent('evt_killed', 'cus_killed'))->assertOk();

        $this->assertCount(1, app(PaymentRecordService::class)->getForUser($user->id));
        // A "feldolgozva" jelölés feldolgozás közben még nem állhat fenn -
        // különben egy ekkor leálló folyamat után elveszne az esemény.
        $this->assertFalse($markedProcessedDuringProcessing);
        $this->assertTrue(StripeWebhookEvent::isProcessed('evt_killed'));
    }

    /**
     * Egy épp feldolgozás alatt álló esemény újabb kézbesítése nem kaphat
     * 200-at (az elveszítené az eseményt, ha az első feldolgozás leáll), és
     * nem is dolgozhatja fel duplán: 409, a Stripe később újraküldi.
     */
    public function test_a_delivery_of_an_event_being_processed_is_rejected_for_a_later_retry(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_in_progress']);
        StripeWebhookEvent::claim('evt_in_progress', 300, 'owner-in-progress');

        $this->postWebhook($this->invoicePaymentFailedEvent('evt_in_progress', 'cus_in_progress'))->assertConflict();
        $this->assertCount(0, app(PaymentRecordService::class)->getForUser($user->id));

        StripeWebhookEvent::release('evt_in_progress', 'owner-in-progress');
        $this->postWebhook($this->invoicePaymentFailedEvent('evt_in_progress', 'cus_in_progress'))->assertOk();
        $this->assertCount(1, app(PaymentRecordService::class)->getForUser($user->id));
    }

    /**
     * A fizetési rekord frissítésének hibáját a handler nem nyelheti el:
     * 500-zal a Stripe újraküldi az eseményt, és a rekord nem marad "pending".
     */
    public function test_a_failed_payment_record_update_is_retried_by_stripe(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $service = Mockery::mock(PaymentRecordService::class)->makePartial();
        $service->shouldReceive('updateStatus')->once()->andThrow(new RuntimeException('DynamoDB timeout'));
        $service->shouldReceive('updateStatus')->passthru();
        $this->app->instance(PaymentRecordService::class, $service);
        $payload = [
            'id' => 'evt_checkout_retry',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_retry',
                'customer' => 'cus_retry',
                'payment_intent' => 'pi_retry',
                'subscription' => null,
                'amount_total' => 0,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id],
            ]],
        ];

        $this->postWebhook($payload)->assertInternalServerError();
        $this->postWebhook($payload)->assertOk();

        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id])->status);
    }

    public function test_invoice_payment_failed_is_a_no_op_for_an_unknown_customer(): void
    {
        $response = $this->postWebhook([
            'type' => 'invoice.payment_failed',
            'data' => ['object' => ['customer' => 'cus_unknown', 'amount_due' => 3500, 'currency' => 'huf']],
        ]);

        $response->assertOk();
    }

    public function test_customer_subscription_deleted_logs_a_cancellation_for_the_matching_user(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_cancelled']);

        $this->postWebhook([
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_1', 'customer' => 'cus_cancelled']],
        ])->assertOk();

        $records = app(PaymentRecordService::class)->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::STATUS_CANCELED, $records->first()->status);
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION, $records->first()->type);
    }

    /**
     * Lásd App\Http\Controllers\StripeWebhookController::
     * handleCustomerSubscriptionDeleted() docblockja - a lemondás Free-re
     * viszi vissza a usert, a cache-elt QR-csomagnak (App\Services\
     * QrService::getPlanForUser()) ezt azonnal tükröznie kell, nem várva
     * meg a cache lejártát.
     */
    public function test_customer_subscription_deleted_forgets_the_cached_qr_plan(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_cancelled_qr']);
        Cache::put(SubscriptionPlan::planCacheKey($user->id), SubscriptionPlan::Premium, now()->addDay());

        $this->postWebhook([
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_qr_1', 'customer' => 'cus_cancelled_qr']],
        ])->assertOk();

        $this->assertNull(Cache::get(SubscriptionPlan::planCacheKey($user->id)));
    }

    /**
     * Lásd App\Http\Controllers\StripeWebhookController::
     * handleCustomerSubscriptionUpdated() docblockja.
     */
    public function test_customer_subscription_updated_forgets_the_cached_qr_plan(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_updated_qr']);
        Cache::put(SubscriptionPlan::planCacheKey($user->id), SubscriptionPlan::Free, now()->addDay());

        $this->postWebhook([
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_qr_2',
                'customer' => 'cus_updated_qr',
                'status' => 'active',
                'items' => ['data' => [[
                    'id' => 'si_1',
                    'price' => ['id' => 'price_premium_test', 'product' => 'prod_test'],
                    'quantity' => 1,
                ]]],
            ]],
        ])->assertOk();

        $this->assertNull(Cache::get(SubscriptionPlan::planCacheKey($user->id)));
    }

    /**
     * Lásd App\Http\Controllers\StripeWebhookController::
     * handleCustomerSubscriptionCreated() docblockja.
     */
    public function test_customer_subscription_created_forgets_the_cached_qr_plan(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_created_qr']);
        Cache::put(SubscriptionPlan::planCacheKey($user->id), SubscriptionPlan::Free, now()->addDay());

        $this->postWebhook([
            'type' => 'customer.subscription.created',
            'data' => ['object' => [
                'id' => 'sub_qr_3',
                'customer' => 'cus_created_qr',
                'status' => 'active',
                'items' => ['data' => [[
                    'id' => 'si_2',
                    'price' => ['id' => 'price_premium_test', 'product' => 'prod_test'],
                    'quantity' => 1,
                ]]],
            ]],
        ])->assertOk();

        $this->assertNull(Cache::get(SubscriptionPlan::planCacheKey($user->id)));
    }

    public function test_a_completed_checkout_frees_the_users_open_checkout_session(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        OpenCheckoutSession::remember($user->id, 'default', 'cs_done', 'https://checkout.stripe.test/cs_done', 'price_standard_test', now()->addHour()->getTimestamp());

        $this->postWebhook([
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_done',
                'customer' => 'cus_done',
                'payment_intent' => null,
                'subscription' => 'sub_done',
                'amount_total' => 0,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id, 'subscription_type' => 'default'],
            ]],
        ])->assertOk();

        $this->assertNull(OpenCheckoutSession::find($user->id, 'default'));
    }

    /**
     * Ha a védelem ellenére két érvényes, azonos típusú előfizetés lett
     * (dupla terhelés), a hibajelentő jelez az adminnak.
     */
    public function test_a_second_valid_subscription_of_the_same_type_is_reported(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_twice']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_first',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);

        $this->postWebhook([
            'type' => 'customer.subscription.created',
            'data' => ['object' => [
                'id' => 'sub_second',
                'customer' => 'cus_twice',
                'status' => 'active',
                'metadata' => ['type' => 'default'],
                'items' => ['data' => [[
                    'id' => 'si_second',
                    'price' => ['id' => 'price_standard_test', 'product' => 'prod_test'],
                    'quantity' => 1,
                ]]],
            ]],
        ])->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'sub_first, sub_second'));
    }

    /**
     * A korábban past_due (nem érvényes) előfizetés az updated eseménynél válik
     * újra érvényessé, ha a Stripe utólag beszedi a számláját - a dupla
     * előfizetés ekkor jön létre, ezért itt is jelezni kell.
     */
    public function test_a_subscription_that_becomes_valid_again_next_to_another_one_is_reported(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_twice']);
        foreach (['sub_new' => 'active', 'sub_old' => 'past_due'] as $stripeId => $status) {
            $user->subscriptions()->create([
                'type' => 'default',
                'stripe_id' => $stripeId,
                'stripe_status' => $status,
                'stripe_price' => 'price_standard_test',
                'quantity' => 1,
            ]);
        }

        $this->postWebhook([
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_old',
                'customer' => 'cus_twice',
                'status' => 'active',
                'metadata' => ['type' => 'default'],
                'items' => ['data' => [[
                    'id' => 'si_old',
                    'price' => ['id' => 'price_standard_test', 'product' => 'prod_test'],
                    'quantity' => 1,
                ]]],
            ]],
        ])->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'Dupla előfizetés') && str_contains($e->getMessage(), 'sub_old'));
    }

    /**
     * Az appon kívül (Stripe Dashboard) indított visszatérítés helyesbítő
     * számláját egy késleltetett job intézi (lásd DocumentExternalRefundsJob).
     */
    public function test_a_refunded_charge_schedules_the_documentation_of_external_refunds(): void
    {
        Queue::fake([DocumentExternalRefundsJob::class]);
        User::factory()->create(['stripe_id' => 'cus_refund']);

        $this->postWebhook([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_refunded',
                'customer' => 'cus_refund',
                'payment_intent' => 'pi_refunded',
                'amount_refunded' => 1000,
                'currency' => 'huf',
            ]],
        ])->assertOk();

        Queue::assertPushed(
            DocumentExternalRefundsJob::class,
            fn (DocumentExternalRefundsJob $job) => $job->chargeId === 'ch_refunded' && $job->paymentIntentId === 'pi_refunded' && $job->delay !== null,
        );
    }

    /**
     * Elvesztett vitánál a bank visszaadta a pénzt, de az előfizetés tovább
     * fut - ez döntést kér, az adminnak jelezzük.
     */
    public function test_a_lost_dispute_is_reported_with_the_users_valid_subscriptions(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['stripe_id' => 'cus_1']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_disputed',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);
        $this->fakeStripeCharge('ch_1', 'cus_1');

        $this->postWebhook([
            'type' => 'charge.dispute.closed',
            'data' => ['object' => [
                'id' => 'dp_lost',
                'charge' => 'ch_1',
                'payment_intent' => 'pi_1',
                'amount' => 3500,
                'currency' => 'huf',
                'status' => 'lost',
            ]],
        ])->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'dp_lost') && str_contains($e->getMessage(), 'sub_disputed'));
    }

    /**
     * Titok nélkül a Cashier nem ellenőrzi az aláírást - lokál/teszt
     * környezeten kívül ezért semmilyen esemény nem dolgozódik fel (hamis
     * eseménnyel ingyenes előfizetés vagy idegen számla lenne kérhető).
     */
    public function test_without_a_webhook_secret_no_event_is_processed_outside_local_environments(): void
    {
        Exceptions::fake();
        Queue::fake([CreatePendingInvoiceJob::class]);
        config(['cashier.webhook.secret' => null]);
        $user = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        // A környezetet csak a kérés idejére váltjuk 'production'-re: azon kívül a
        // Dynamo-modellek a _test utótag nélküli (CI-ben nem létező) táblákat céloznák.
        $this->app['env'] = 'production';

        $response = $this->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'id' => 'evt_forged',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_forged',
                'customer' => 'cus_forged',
                'payment_intent' => 'pi_forged',
                'subscription' => null,
                'amount_total' => 2000,
                'currency' => 'huf',
                'metadata' => ['user_id' => (string) $user->id, 'payment_record_id' => $record->id],
            ]],
        ]));

        $this->app['env'] = 'testing';
        $response->assertInternalServerError();

        $this->assertSame(PaymentRecordService::STATUS_PENDING, DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id])->status);
        Queue::assertNotPushed(CreatePendingInvoiceJob::class);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'STRIPE_WEBHOOK_SECRET'));
    }
}
