<?php

namespace Tests\Feature\Admin;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\AbuseSignalKind;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Enums\WithdrawalRequestStatus;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\Refund;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\AbuseBlocklistService;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\Refund as StripeRefund;
use Stripe\StripeClient;
use Tests\TestCase;

class AdminRefundControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_regular_user_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.refunds.index'))
            ->assertForbidden();
    }

    public function test_lists_the_invoices_of_the_searched_user_with_the_refundable_amount(): void
    {
        $invoice = $this->issuedInvoice(3500);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.refunds.index', ['user_query' => $invoice->billingAccount->user->email]))
            ->assertSee($invoice->invoice_number)
            ->assertSee(route('admin.refunds.store', $invoice), false);
    }

    public function test_the_immediate_performance_checkbox_is_prefilled_from_the_recorded_checkout_request(): void
    {
        $invoice = $this->issuedInvoice(3500);
        $invoice->forceFill(['stripe_subscription_id' => 'sub_recorded'])->save();
        $user = $invoice->billingAccount->user;
        $admin = User::factory()->billingAdmin()->create();

        // Rögzített kérés nélkül nincs előjelölve.
        $this->actingAs($admin)->get(route('admin.refunds.index', ['user_query' => $user->email]))
            ->assertDontSee('id="ipa-'.$invoice->id.'" checked', false);

        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, PaymentRecordService::STATUS_SUCCEEDED, [
            'stripe_subscription_id' => 'sub_recorded',
            'immediate_performance_acknowledged_at' => now()->toIso8601String(),
        ]);

        $this->actingAs($admin)->get(route('admin.refunds.index', ['user_query' => $user->email]))
            ->assertSee('id="ipa-'.$invoice->id.'" checked', false);

        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());
    }

    public function test_warns_when_the_email_belonged_to_a_deleted_account_with_a_purchase(): void
    {
        $invoice = $this->issuedInvoice(3500);
        $user = $invoice->billingAccount->user;
        $admin = User::factory()->billingAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.refunds.index', ['user_query' => $user->email]))
            // Az oldal súgókártyája (admin-guide) a doksi példáját is tartalmazza, ezért a
            // tényleges riasztást a pontos, egyetlen jelet felsoroló szöveggel keressük.
            ->assertDontSee('(egyező jel: e-mail-cím)');

        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, $user->email);

        $this->actingAs($admin)
            ->get(route('admin.refunds.index', ['user_query' => $user->email]))
            ->assertSee(__('admin.refunds.repeat_purchase_warning', ['signals' => __('admin.refunds.signal_kinds.email')]));
    }

    public function test_calculate_returns_the_statutory_decision_without_charging_anything(): void
    {
        $this->travelTo('2026-01-11 00:00:00');
        $invoice = $this->issuedInvoice(3000);
        $stripe = $this->fakeStripe();

        $response = $this->actingAs(User::factory()->billingAdmin()->create())
            ->postJson(route('admin.refunds.calculate', $invoice), [
                'refund_reason' => RefundReason::Goodwill->value,
                'period_start' => '2026-01-01 00:00:00',
                'period_end' => '2026-01-31 00:00:00',
            ]);

        $response->assertOk()->assertJson([
            'eligible' => true,
            'amount_minor' => 2000,
            'refundable_amount' => 3000,
            'rule_code' => RefundRuleCode::DefaultGoodwillProrata->value,
        ]);
        $stripe->refunds->shouldNotHaveReceived('create');
    }

    public function test_calculate_proposes_the_prorated_amount_for_a_repeat_withdrawal(): void
    {
        $this->travelTo('2026-01-11 00:00:00');
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        Cache::flush();
        $invoice = $this->issuedInvoice(3000);
        $admin = User::factory()->billingAdmin()->compliant()->create();
        $payload = [
            'refund_reason' => RefundReason::StatutoryWithdrawal->value,
            'jurisdiction_country' => 'HU',
            'period_start' => '2026-01-01 00:00:00',
            'period_end' => '2026-01-31 00:00:00',
            'contract_started_at' => '2026-01-01',
            'withdrawal_requested_at' => '2026-01-11',
        ];

        // Első alkalommal (nincs korábbi törölt, vásárlásos fiók): teljes összeg.
        $this->actingAs($admin)->postJson(route('admin.refunds.calculate', $invoice), $payload)
            ->assertOk()
            ->assertJson(['amount_minor' => 3000, 'rule_code' => RefundRuleCode::EuWithdrawal14d->value]);

        // Ugyanezzel az e-mail-címmel korábban törölt, vásárlásos fiók: arányos javaslat.
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, $invoice->billingAccount->user->email);

        $this->actingAs($admin)->postJson(route('admin.refunds.calculate', $invoice), $payload)
            ->assertOk()
            ->assertJson(['amount_minor' => 2000, 'rule_code' => RefundRuleCode::EuWithdrawalRepeatProrata->value]);
    }

    public function test_the_pending_withdrawal_requests_are_listed_and_prefill_the_statutory_fields(): void
    {
        $invoice = $this->issuedInvoice(3500);
        $user = $invoice->billingAccount->user;
        WithdrawalRequest::factory()->create([
            'user_id' => $user->id,
            'plan_label' => 'Premium',
            'stripe_subscription_id' => $invoice->stripe_subscription_id,
            'contract_started_at' => '2026-01-02 10:00:00',
            'requested_at' => '2026-01-09 12:00:00',
            'period_start' => '2026-01-02 10:00:00',
            'period_end' => '2026-02-01 10:00:00',
        ]);
        $admin = User::factory()->billingAdmin()->create();

        $this->actingAs($admin)->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertSee(__('admin.withdrawals.pending_title', ['count' => 1]))
            ->assertSee($user->email)
            ->assertSee('Premium');

        $this->actingAs($admin)->get(route('admin.refunds.index', ['user_query' => $user->email]))
            ->assertOk()
            ->assertSee('name="contract_started_at" class="form-control form-control-sm" value="2026-01-02"', false)
            ->assertSee('name="withdrawal_requested_at" class="form-control form-control-sm" value="2026-01-09"', false);
    }

    /**
     * A 14 napos elállás visszatérítése a fióktörléstől független: a törölt (anonimizált)
     * fiók függő kérelmét is meg kell tudni nyitni, és a számlái visszatéríthetők.
     */
    public function test_the_pending_withdrawal_of_a_deleted_account_can_be_opened_by_id(): void
    {
        $invoice = $this->issuedInvoice(3500);
        $user = $invoice->billingAccount->user;
        WithdrawalRequest::factory()->create(['user_id' => $user->id, 'plan_label' => 'Premium']);
        $user->forceFill(['email' => "deleted-{$user->id}@deleted.local", 'deleted_at' => now()])->save();
        $admin = User::factory()->billingAdmin()->create();

        $list = $this->actingAs($admin)->get(route('admin.refunds.index'));
        $opened = $this->actingAs($admin)->get(route('admin.refunds.index', ['user_query' => $user->id]));

        $list->assertSee(route('admin.refunds.index', ['user_query' => $user->id]), false);
        $opened->assertSee(__('admin.refunds.deleted_account_notice'));
        $opened->assertSee(route('admin.refunds.store', ['invoice' => $invoice->id, 'user_query' => $user->id]), false);
    }

    public function test_a_statutory_withdrawal_refund_marks_the_pending_request_as_refunded(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();
        $withdrawal = WithdrawalRequest::factory()->create(['user_id' => $invoice->billingAccount->user_id]);
        $admin = User::factory()->billingAdmin()->create();

        $this->actingAs($admin)
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(2000, (string) Str::uuid()))
            ->assertSessionHas('success');

        $withdrawal->refresh();
        $this->assertSame(WithdrawalRequestStatus::Refunded, $withdrawal->status);
        $this->assertSame($admin->id, $withdrawal->handled_by);
        $this->assertNotNull($withdrawal->handled_at);
    }

    public function test_the_admin_can_close_a_pending_withdrawal_request_with_a_note(): void
    {
        $withdrawal = WithdrawalRequest::factory()->create();
        $admin = User::factory()->billingAdmin()->create();

        $this->actingAs($admin)->post(route('admin.refunds.withdrawals.close', $withdrawal))->assertSessionHasErrors('note');

        $this->actingAs($admin)
            ->post(route('admin.refunds.withdrawals.close', $withdrawal), ['note' => 'Határidőn túli.'])
            ->assertRedirect(route('admin.refunds.index'))
            ->assertSessionHas('success', __('admin.withdrawals.closed'));

        $withdrawal->refresh();
        $this->assertSame(WithdrawalRequestStatus::Closed, $withdrawal->status);
        $this->assertSame('Határidőn túli.', $withdrawal->note);

        $this->actingAs($admin)
            ->post(route('admin.refunds.withdrawals.close', $withdrawal), ['note' => 'Újra.'])
            ->assertSessionHas('error', __('admin.withdrawals.already_handled'));
    }

    public function test_a_regular_user_cannot_close_a_withdrawal_request(): void
    {
        $withdrawal = WithdrawalRequest::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('admin.refunds.withdrawals.close', $withdrawal), ['note' => 'x'])
            ->assertForbidden();
    }

    public function test_calculate_rejects_a_period_that_ends_before_it_starts(): void
    {
        $invoice = $this->issuedInvoice(3000);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->postJson(route('admin.refunds.calculate', $invoice), [
                'refund_reason' => RefundReason::Goodwill->value,
                'period_start' => '2026-01-31',
                'period_end' => '2026-01-01',
            ])
            ->assertJsonValidationErrors(['period_end']);
    }

    public function test_a_full_refund_charges_stripe_cancels_the_invoice_and_records_the_refund(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $stripe = $this->fakeStripe();
        $token = (string) Str::uuid();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(3500, $token, RefundRuleCode::EuWithdrawal14d))
            ->assertRedirect()
            ->assertSessionHas('success');

        $stripe->refunds->shouldHaveReceived('create')->once()->with(
            ['payment_intent' => 'pi_test_1', 'amount' => 3500],
            ['idempotency_key' => 'manual_refund:'.$token],
        );
        Bus::assertDispatched(CancelInvoiceJob::class);
        Bus::assertNotDispatched(CreatePartialCreditNoteJob::class);
        $this->assertDatabaseHas('refunds', [
            'invoice_id' => $invoice->id,
            'provider_refund_id' => 're_test_1',
            'amount' => 3500,
            'reason' => RefundReason::StatutoryWithdrawal->value,
            'rule_code' => RefundRuleCode::EuWithdrawal14d->value,
            'jurisdiction_country' => 'HU',
        ]);
    }

    /**
     * Az audit-sor joghatósága az, amivel az admin a "Számítás"-t futtatta -
     * nem a számlázási fiók országa, ha az admin felülírta (különben a
     * jurisdiction_* és a computed_rule_code más joghatóságra vonatkozna).
     */
    public function test_the_refund_record_keeps_the_jurisdiction_the_admin_calculated_with(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Germany', 'code' => 'DE', 'default_locale' => 'de']);
        Cache::flush();
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();

        $this->actingAs(User::factory()->billingAdmin()->compliant()->create())
            ->post(route('admin.refunds.store', $invoice), [
                ...$this->refundPayload(3500, (string) Str::uuid(), RefundRuleCode::EuWithdrawal14d),
                'jurisdiction_country' => 'de',
                'jurisdiction_state' => '',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('refunds', [
            'invoice_id' => $invoice->id,
            'jurisdiction_country' => 'DE',
            'jurisdiction_region' => 'EU',
            'rule_code' => RefundRuleCode::EuWithdrawal14d->value,
        ]);
    }

    public function test_a_us_state_given_by_the_admin_is_kept_in_the_refund_metadata(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), [
                ...$this->refundPayload(3500, (string) Str::uuid(), RefundRuleCode::UsNyPriceIncreaseProrata),
                'jurisdiction_country' => 'US',
                'jurisdiction_state' => 'ny',
            ])
            ->assertSessionHas('success');

        $refund = Refund::where('invoice_id', $invoice->id)->sole();
        $this->assertSame('US', $refund->jurisdiction_country);
        $this->assertSame('NY', $refund->metadata['jurisdiction_state']);
    }

    public function test_calculate_accepts_a_lowercase_country_code(): void
    {
        $this->travelTo('2026-01-11 00:00:00');
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        Cache::flush();
        $invoice = $this->issuedInvoice(3000);

        $this->actingAs(User::factory()->billingAdmin()->compliant()->create())
            ->postJson(route('admin.refunds.calculate', $invoice), [
                'refund_reason' => RefundReason::StatutoryWithdrawal->value,
                'jurisdiction_country' => 'hu',
                'period_start' => '2026-01-01 00:00:00',
                'period_end' => '2026-01-31 00:00:00',
                'contract_started_at' => '2026-01-01',
                'withdrawal_requested_at' => '2026-01-11',
            ])
            ->assertOk()
            ->assertJson(['rule_code' => RefundRuleCode::EuWithdrawal14d->value]);
    }

    public function test_the_jurisdiction_fields_are_prefilled_from_the_users_billing_address(): void
    {
        $invoice = $this->issuedInvoice(3500);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.refunds.index', ['user_query' => $invoice->billingAccount->user->email]))
            ->assertSeeInOrder(['name="jurisdiction_country"', 'value="HU"', 'name="jurisdiction_state"'], false);
    }

    public function test_a_partial_refund_creates_a_pending_credit_note(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(1000, (string) Str::uuid()))
            ->assertSessionHas('success');

        $creditNote = Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $invoice->id)->sole();
        $this->assertSame(-1000, $creditNote->total);
        $this->assertSame(InvoiceStatus::Pending, $creditNote->status);
        Bus::assertDispatched(CreatePartialCreditNoteJob::class);
        Bus::assertNotDispatched(CancelInvoiceJob::class);
        $this->assertSame(RefundRuleCode::AdminDiscretionary, Refund::sole()->rule_code);
    }

    /**
     * A dupla beküldés második kérése a Stripe idempotency key miatt
     * ugyanazt a visszatérítést kapja vissza - ne rögzüljön kétszer.
     */
    public function test_a_resubmitted_form_does_not_record_the_same_refund_twice(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();
        $admin = User::factory()->billingAdmin()->create();
        $payload = $this->refundPayload(1000, (string) Str::uuid());

        $this->actingAs($admin)->post(route('admin.refunds.store', $invoice), $payload)->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.refunds.store', $invoice), $payload)
            ->assertSessionHas('info', __('admin.refunds.already_recorded'));

        $this->assertSame(1, Refund::count());
        $this->assertSame(1, Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $invoice->id)->count());
        Bus::assertDispatchedTimes(CreatePartialCreditNoteJob::class, 1);
    }

    public function test_the_remainder_after_a_partial_refund_gets_a_credit_note_not_a_full_cancellation(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $invoice->update(['tax' => 745, 'subtotal' => 2755]);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')->andReturn(
            StripeRefund::constructFrom(['id' => 're_first']),
            StripeRefund::constructFrom(['id' => 're_second']),
        );
        $admin = User::factory()->billingAdmin()->create();

        $this->actingAs($admin)->post(route('admin.refunds.store', $invoice), $this->refundPayload(1000, (string) Str::uuid()));
        $this->actingAs($admin)->post(route('admin.refunds.store', $invoice->fresh()), $this->refundPayload(2500, (string) Str::uuid()))
            ->assertSessionHas('success');

        Bus::assertNotDispatched(CancelInvoiceJob::class);
        Bus::assertDispatchedTimes(CreatePartialCreditNoteJob::class, 2);

        $creditNotes = Invoice::where('type', InvoiceType::CreditNote)->where('related_invoice_id', $invoice->id)->get();
        $this->assertSame(-3500, (int) $creditNotes->sum('total'));
        // A helyesbítések áfája együtt pontosan az eredeti számla áfáját adja.
        $this->assertSame(-745, (int) $creditNotes->sum('tax'));
    }

    public function test_rejects_an_amount_above_the_refundable_amount_without_charging_stripe(): void
    {
        $invoice = $this->issuedInvoice(3500);
        $stripe = $this->fakeStripe();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(3501, (string) Str::uuid()))
            ->assertSessionHas('error', __('admin.refunds.amount_exceeds', ['amount' => 3500]));

        $stripe->refunds->shouldNotHaveReceived('create');
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_rejects_an_invoice_without_a_stripe_payment(): void
    {
        $invoice = $this->issuedInvoice(3500, paymentIntentId: null);
        $stripe = $this->fakeStripe();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(3500, (string) Str::uuid()))
            ->assertSessionHas('error', __('admin.refunds.not_refundable'));

        $stripe->refunds->shouldNotHaveReceived('create');
    }

    public function test_a_stripe_failure_records_nothing(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.refunds.store', $invoice), $this->refundPayload(3500, (string) Str::uuid()))
            ->assertSessionHas('error', __('admin.refunds.stripe_failed').'network down');

        Bus::assertNothingDispatched();
        $this->assertDatabaseCount('refunds', 0);
    }

    /**
     * Regresszió: a DynamoPaymentRecord $fillable listájából hiányzott a
     * reason / issued_by_admin_id / invoice_id, ezért a fizetési naplóba írt
     * visszatérítés-rekord ezeket csendben eldobta.
     */
    public function test_an_admin_refund_stores_reason_admin_and_invoice_on_the_payment_record(): void
    {
        Bus::fake([CancelInvoiceJob::class, CreatePartialCreditNoteJob::class]);
        $invoice = $this->issuedInvoice(3500);
        $this->fakeStripe();
        $admin = User::factory()->billingAdmin()->create();
        $userId = $invoice->billingAccount->user_id;

        try {
            $this->actingAs($admin)
                ->post(route('admin.refunds.store', $invoice), $this->refundPayload(3500, (string) Str::uuid()))
                ->assertSessionHas('success');

            $record = app(PaymentRecordService::class)->getForUser($userId)
                ->first(fn (DynamoPaymentRecord $r) => $r->type === PaymentRecordService::TYPE_REFUND);

            $this->assertNotNull($record);
            $this->assertSame('Ügyfél kérésére', $record->reason);
            $this->assertEquals($admin->id, $record->issued_by_admin_id);
            $this->assertEquals($invoice->id, $record->invoice_id);
            $this->assertSame(3500, (int) $record->amount);
        } finally {
            DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $r) => $r->delete());
        }
    }

    /**
     * A Cashier::stripe() a containerből kéri a StripeClient-et (paraméterekkel,
     * ezért instance() helyett bind() kell) - így nem megy ki valódi hívás.
     */
    private function fakeStripe(): MockInterface
    {
        $refunds = Mockery::spy();
        $refunds->shouldReceive('create')->andReturn(StripeRefund::constructFrom(['id' => 're_test_1']))->byDefault();
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->refunds = $refunds;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    private function issuedInvoice(int $amount, ?string $paymentIntentId = 'pi_test_1'): Invoice
    {
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $billingAccount = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice(
            $billingAccount,
            (string) Str::uuid(),
            [new InvoiceItemData('Előfizetés', 1, 'db', $amount, 'gross', new TaxData('27%'))],
            InvoicePaymentMethod::Card,
            stripePaymentIntentId: $paymentIntentId,
        );

        return $service->issueInvoice($invoice)->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function refundPayload(int $amount, string $token, ?RefundRuleCode $computedRuleCode = null): array
    {
        return [
            'amount' => $amount,
            'reason' => 'Ügyfél kérésére',
            'refund_reason' => RefundReason::StatutoryWithdrawal->value,
            'computed_rule_code' => $computedRuleCode?->value ?? '',
            'refund_token' => $token,
        ];
    }
}
