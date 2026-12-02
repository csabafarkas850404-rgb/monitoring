<?php

namespace Tests\Feature;

use App\Models\DynamoPaymentRecord;
use App\Models\User;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentRecordServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentRecordService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(PaymentRecordService::class);
    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    public function test_create_pending_creates_a_pending_record(): void
    {
        $user = User::factory()->create();

        $record = $this->service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->assertSame($user->id, $record->user_id);
        $this->assertSame(PaymentRecordService::TYPE_ONE_TIME, $record->type);
        $this->assertSame(PaymentRecordService::STATUS_PENDING, $record->status);
        $this->assertNotNull($record->id);
    }

    public function test_update_status_updates_an_existing_record(): void
    {
        $user = User::factory()->create();
        $record = $this->service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $updated = $this->service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 2000,
            'currency' => 'huf',
        ]);

        $this->assertNotNull($updated);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $updated->status);
        $this->assertSame(2000, $updated->amount);
        $this->assertSame('huf', $updated->currency);
    }

    public function test_update_status_returns_null_for_an_unknown_record(): void
    {
        $user = User::factory()->create();

        $result = $this->service->updateStatus($user->id, 'never-created-id', PaymentRecordService::STATUS_SUCCEEDED);

        $this->assertNull($result);
    }

    public function test_mark_canceled_if_pending_cancels_a_pending_record(): void
    {
        $user = User::factory()->create();
        $record = $this->service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $updated = $this->service->markCanceledIfPending($user->id, $record->id);

        $this->assertNotNull($updated);
        $this->assertSame(PaymentRecordService::STATUS_CANCELED, $updated->status);
    }

    public function test_mark_canceled_if_pending_does_not_overwrite_a_non_pending_record(): void
    {
        $user = User::factory()->create();
        $record = $this->service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);
        $this->service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED);

        $result = $this->service->markCanceledIfPending($user->id, $record->id);

        $this->assertNull($result);
        $stillSucceeded = $this->service->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $stillSucceeded->status);
    }

    /**
     * A még "pending"-ként beolvasott rekord lemondása nem írhatja felül a
     * közben (checkout.session.completed webhook) "succeeded"-re állt
     * rekordot és a Stripe-azonosítóit - a feltételt maga az írás ellenőrzi.
     */
    public function test_a_stale_pending_record_cannot_be_canceled_after_it_succeeded_meanwhile(): void
    {
        $user = User::factory()->create();
        $record = $this->service->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        $stale = DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id]);
        $this->service->updateStatus($user->id, $record->id, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_paid']);

        $canceled = $stale->updateIf(['status' => PaymentRecordService::STATUS_CANCELED], '#status = :pending', ['#status' => 'status'], [':pending' => PaymentRecordService::STATUS_PENDING]);

        $this->assertFalse($canceled);
        $stored = DynamoPaymentRecord::find(['user_id' => $user->id, 'id' => $record->id]);
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $stored->status);
        $this->assertSame('pi_paid', $stored->stripe_payment_intent_id);
    }

    public function test_mark_canceled_if_pending_returns_null_for_an_unknown_record(): void
    {
        $user = User::factory()->create();

        $result = $this->service->markCanceledIfPending($user->id, 'never-created-id');

        $this->assertNull($result);
    }

    public function test_log_refund_if_not_already_logged_creates_a_refund_record(): void
    {
        $user = User::factory()->create();

        $this->service->logRefundIfNotAlreadyLogged($user->id, 'pi_test_1', 2000, 'huf');

        $records = $this->service->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_REFUND, $records->first()->type);
        $this->assertSame(PaymentRecordService::STATUS_REFUNDED, $records->first()->status);
        $this->assertSame('pi_test_1', $records->first()->stripe_payment_intent_id);
        $this->assertSame(2000, $records->first()->amount);
    }

    public function test_log_refund_if_not_already_logged_skips_a_duplicate(): void
    {
        $user = User::factory()->create();
        $this->service->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_REFUND, PaymentRecordService::STATUS_REFUNDED, [
            'stripe_payment_intent_id' => 'pi_test_2',
            'amount' => 1500,
        ]);

        $this->service->logRefundIfNotAlreadyLogged($user->id, 'pi_test_2', 1500, 'huf');

        $this->assertCount(1, $this->service->getForUser($user->id));
    }

    public function test_log_refund_if_not_already_logged_logs_a_second_partial_refund_separately(): void
    {
        $user = User::factory()->create();
        $this->service->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_REFUND, PaymentRecordService::STATUS_REFUNDED, [
            'stripe_payment_intent_id' => 'pi_test_3',
            'amount' => 500,
        ]);

        $this->service->logRefundIfNotAlreadyLogged($user->id, 'pi_test_3', 1000, 'huf');

        $this->assertCount(2, $this->service->getForUser($user->id));
    }

    public function test_log_dispute_opened_creates_a_disputed_record(): void
    {
        $user = User::factory()->create();

        $this->service->logDisputeOpened($user->id, 'pi_test_4', 2000, 'huf', 'dp_test_1');

        $records = $this->service->getForUser($user->id);
        $this->assertCount(1, $records);
        $this->assertSame(PaymentRecordService::TYPE_DISPUTE, $records->first()->type);
        $this->assertSame(PaymentRecordService::STATUS_DISPUTED, $records->first()->status);
        $this->assertSame('dp_test_1', $records->first()->stripe_dispute_id);
    }

    public function test_log_dispute_opened_is_idempotent_for_the_same_dispute(): void
    {
        $user = User::factory()->create();

        $this->service->logDisputeOpened($user->id, 'pi_test_5', 2000, 'huf', 'dp_test_2');
        $this->service->logDisputeOpened($user->id, 'pi_test_5', 2000, 'huf', 'dp_test_2');

        $this->assertCount(1, $this->service->getForUser($user->id));
    }

    public function test_log_dispute_closed_marks_a_won_dispute_as_succeeded(): void
    {
        $user = User::factory()->create();

        $this->service->logDisputeClosed($user->id, 'pi_test_6', 2000, 'huf', 'dp_test_3', 'won');

        $record = $this->service->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_SUCCEEDED, $record->status);
        $this->assertSame('won', $record->dispute_outcome);
    }

    public function test_log_dispute_closed_marks_a_lost_dispute_as_refunded(): void
    {
        $user = User::factory()->create();

        $this->service->logDisputeClosed($user->id, 'pi_test_7', 2000, 'huf', 'dp_test_4', 'lost');

        $record = $this->service->getForUser($user->id)->first();
        $this->assertSame(PaymentRecordService::STATUS_REFUNDED, $record->status);
        $this->assertSame('lost', $record->dispute_outcome);
    }

    public function test_log_dispute_closed_is_idempotent_for_the_same_dispute_and_outcome(): void
    {
        $user = User::factory()->create();

        $this->service->logDisputeClosed($user->id, 'pi_test_8', 2000, 'huf', 'dp_test_5', 'won');
        $this->service->logDisputeClosed($user->id, 'pi_test_8', 2000, 'huf', 'dp_test_5', 'won');

        $this->assertCount(1, $this->service->getForUser($user->id));
    }

    public function test_log_creates_a_standalone_record(): void
    {
        $user = User::factory()->create();

        $record = $this->service->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL, PaymentRecordService::STATUS_FAILED, [
            'amount' => 3500,
        ]);

        $this->assertSame(PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL, $record->type);
        $this->assertSame(PaymentRecordService::STATUS_FAILED, $record->status);
        $this->assertSame(3500, $record->amount);
    }

    public function test_get_for_user_returns_only_that_users_records(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->service->createPending($userA->id, PaymentRecordService::TYPE_ONE_TIME);
        $this->service->createPending($userA->id, PaymentRecordService::TYPE_SUBSCRIPTION);
        $this->service->createPending($userB->id, PaymentRecordService::TYPE_ONE_TIME);

        $aRecords = $this->service->getForUser($userA->id);
        $bRecords = $this->service->getForUser($userB->id);

        $this->assertCount(2, $aRecords);
        $this->assertCount(1, $bRecords);
        $this->assertTrue($aRecords->every(fn (DynamoPaymentRecord $r) => $r->user_id === $userA->id));
    }

    public function test_get_for_user_returns_records_newest_first(): void
    {
        $user = User::factory()->create();

        $first = $this->service->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $this->travelTo(now()->addSecond());
        $second = $this->service->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION);

        $records = $this->service->getForUser($user->id);

        $this->assertSame($second->id, $records->first()->id);
        $this->assertSame($first->id, $records->last()->id);
    }
}
