<?php

namespace Tests\Feature;

use App\Enums\AbuseSignalKind;
use App\Models\DynamoPaymentRecord;
use App\Models\User;
use App\Models\UserAbuseSignal;
use App\Services\AbuseBlocklistService;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTestStripePaymentControllerTest extends TestCase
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

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.test.stripe-payment.index'))->assertForbidden();
    }

    public function test_admin_sees_the_form(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.test.stripe-payment.index'));

        $response->assertOk();
        $response->assertSee('checkout.session.completed');
    }

    public function test_create_own_pending_record_stores_it_for_the_current_admin(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.test.stripe-payment.own-pending'));

        $response->assertRedirect(route('admin.test.stripe-payment.index'));

        $records = app(PaymentRecordService::class)->getForUser($admin->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::STATUS_PENDING, $records->first()->status);
    }

    public function test_create_user_pending_record_stores_it_for_the_selected_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('admin.test.stripe-payment.user-pending'), [
            'user_id' => $target->id,
            'type' => PaymentRecordService::TYPE_SUBSCRIPTION,
        ]);

        $response->assertRedirect(route('admin.test.stripe-payment.index', ['user_query' => $target->id]));

        $records = app(PaymentRecordService::class)->getForUser($target->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION, $records->first()->type);
    }

    /**
     * A checkout.session.completed/expired ágak a payment_record_id + user_id
     * alapján azonosítanak - customer ID nélkül is tesztelhetők, lásd
     * AdminTestStripePaymentController::buildEventPayload().
     */
    public function test_send_webhook_for_checkout_session_completed_marks_the_pending_record_succeeded(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $record = app(PaymentRecordService::class)->createPending($target->id, PaymentRecordService::TYPE_ONE_TIME);

        $response = $this->actingAs($admin)->post(route('admin.test.stripe-payment.webhook'), [
            'event_type' => 'checkout.session.completed',
            'user_id' => $target->id,
            'payment_record_id' => $record->id,
            'amount' => 2500,
            'currency' => 'huf',
        ]);

        $response->assertRedirect(route('admin.test.stripe-payment.index', ['user_query' => $target->id]));
        $response->assertSessionHas('success');

        $updated = app(PaymentRecordService::class)->getForUser($target->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
        $this->assertSame(2500, (int) $updated->amount);
    }

    /**
     * A customer-alapú ágak (itt: customer.subscription.deleted) a Stripe
     * customer ID -> user lookupon keresztül azonosítanak (lásd
     * StripeWebhookController::getUserByStripeId()).
     */
    public function test_send_webhook_for_customer_subscription_deleted_logs_a_cancellation_for_the_matching_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['stripe_id' => 'cus_test_admin_tool']);

        $response = $this->actingAs($admin)->post(route('admin.test.stripe-payment.webhook'), [
            'event_type' => 'customer.subscription.deleted',
            'user_id' => $target->id,
            'stripe_customer_id' => 'cus_test_admin_tool',
            'stripe_subscription_id' => 'sub_test_admin_tool',
        ]);

        $response->assertSessionHas('success');

        $records = app(PaymentRecordService::class)->getForUser($target->id);
        $this->assertTrue($records->contains(
            fn (DynamoPaymentRecord $r) => $r->type === PaymentRecordService::TYPE_SUBSCRIPTION
                && $r->status === PaymentRecordService::STATUS_CANCELED
        ));
    }

    public function test_send_webhook_for_charge_succeeded_stores_the_given_card_fingerprint_for_the_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['stripe_id' => 'cus_test_fp']);

        $this->actingAs($admin)->post(route('admin.test.stripe-payment.webhook'), [
            'event_type' => 'charge.succeeded',
            'user_id' => $target->id,
            'stripe_customer_id' => 'cus_test_fp',
            'card_fingerprint' => 'fp_admin_tool',
        ])->assertSessionHas('success');

        $this->assertTrue(UserAbuseSignal::where('user_id', $target->id)
            ->where('value_hash', AbuseBlocklistService::hash(AbuseSignalKind::Card, 'fp_admin_tool'))
            ->exists());
    }

    public function test_send_webhook_with_an_unknown_event_type_is_rejected_by_validation(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.test.stripe-payment.webhook'), [
            'event_type' => 'not.a.real.event',
        ]);

        $response->assertSessionHasErrors('event_type');
    }
}
