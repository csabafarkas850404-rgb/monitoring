<?php

namespace Tests\Feature;

use App\Models\StripeWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Models\StripeWebhookEvent: a megosztott MySQL-ben élő zár és
 * "feldolgozva" jelölés (a két régióba kézbesített esemény egyszer fut le).
 */
class StripeWebhookEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_first_claim_of_an_event_succeeds_until_it_is_processed(): void
    {
        $this->assertSame(StripeWebhookEvent::CLAIMED, StripeWebhookEvent::claim('evt_a', 300, 'owner-a'));
        $this->assertSame(StripeWebhookEvent::BUSY, StripeWebhookEvent::claim('evt_a', 300, 'owner-a'));

        StripeWebhookEvent::markProcessed('evt_a');

        $this->assertSame(StripeWebhookEvent::PROCESSED, StripeWebhookEvent::claim('evt_a', 300, 'owner-a'));
    }

    public function test_a_released_event_can_be_claimed_again_but_a_processed_one_stays_processed(): void
    {
        StripeWebhookEvent::claim('evt_b', 300, 'owner-b');
        StripeWebhookEvent::release('evt_b', 'owner-b');

        $this->assertSame(StripeWebhookEvent::CLAIMED, StripeWebhookEvent::claim('evt_b', 300, 'owner-b'));

        StripeWebhookEvent::markProcessed('evt_b');
        StripeWebhookEvent::release('evt_b', 'owner-b');

        $this->assertTrue(StripeWebhookEvent::isProcessed('evt_b'));
    }

    public function test_an_expired_lock_is_taken_over(): void
    {
        StripeWebhookEvent::claim('evt_c', 300, 'owner-first');
        $this->travel(6)->minutes();

        $this->assertSame(StripeWebhookEvent::CLAIMED, StripeWebhookEvent::claim('evt_c', 300, 'owner-second'));
        $this->assertSame(StripeWebhookEvent::BUSY, StripeWebhookEvent::claim('evt_c', 300, 'owner-third'));
    }

    public function test_a_failed_delivery_whose_lock_was_taken_over_does_not_release_the_new_lock(): void
    {
        StripeWebhookEvent::claim('evt_slow', 300, 'owner-slow');
        $this->travel(6)->minutes();
        StripeWebhookEvent::claim('evt_slow', 300, 'owner-retry');

        StripeWebhookEvent::release('evt_slow', 'owner-slow');

        $this->assertSame(StripeWebhookEvent::BUSY, StripeWebhookEvent::claim('evt_slow', 300, 'owner-third'));
    }

    public function test_rows_older_than_the_retention_are_pruned(): void
    {
        StripeWebhookEvent::claim('evt_old', 300, 'owner-old');
        $this->travel(StripeWebhookEvent::RETENTION_DAYS + 1)->days();
        StripeWebhookEvent::claim('evt_new', 300, 'owner-new');

        (new StripeWebhookEvent)->pruneAll();

        $this->assertDatabaseMissing('stripe_webhook_events', ['event_id' => 'evt_old']);
        $this->assertDatabaseHas('stripe_webhook_events', ['event_id' => 'evt_new']);
    }
}
