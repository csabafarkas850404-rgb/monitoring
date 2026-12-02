<?php

namespace Tests\Feature\Repositories;

use App\Contracts\SubscriptionRepository;
use App\DTOs\SubscriptionData;
use App\Models\ReportedError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Repositories\EloquentSubscriptionRepository: hibaértesítésre való
 * feliratkozás (vendégként is), a "már feliratkozott" ellenőrzés és a
 * saját feliratkozások lekérése.
 */
class EloquentSubscriptionRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private SubscriptionRepository $repository;

    private ReportedError $error;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(SubscriptionRepository::class);
        $this->error = ReportedError::create([
            'signature' => 'sig', 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'OPEN',
        ]);
    }

    public function test_a_guest_can_subscribe_without_a_user_id(): void
    {
        $subscription = $this->repository->create(new SubscriptionData($this->error->id, null, 'guest@example.com', 'hu'));

        $this->assertNull($subscription->user_id);
        $this->assertSame('guest@example.com', $subscription->email);
        $this->assertCount(1, $this->repository->getSubscribersByErrorId($this->error->id));
    }

    public function test_has_user_subscribed_matches_the_user_or_the_account_email_regardless_of_the_date(): void
    {
        $user = User::factory()->create(['email' => 'Mine@Example.com']);
        $other = User::factory()->create();
        $this->travelTo(now()->subDays(3));
        $this->repository->create(new SubscriptionData($this->error->id, $user->id, $user->email, 'hu'));
        $this->repository->create(new SubscriptionData($this->error->id, null, 'guest-before-login@example.com', 'hu'));
        $this->travelBack();

        $this->assertTrue($this->repository->hasUserSubscribed($user->id, $user->email, $this->error->id));
        $this->assertTrue($this->repository->hasUserSubscribed($other->id, 'Guest-Before-Login@example.com', $this->error->id));
        $this->assertFalse($this->repository->hasUserSubscribed($other->id, $other->email, $this->error->id));
        $this->assertFalse($this->repository->hasUserSubscribed($user->id, $user->email, $this->error->id + 1));
    }

    public function test_a_user_only_sees_and_opens_their_own_subscriptions(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->repository->create(new SubscriptionData($this->error->id, $user->id, $user->email, 'hu'));
        $theirs = $this->repository->create(new SubscriptionData($this->error->id, $other->id, $other->email, 'hu'));

        $this->assertSame([$mine->id], $this->repository->getSubscriptionsForUser($user->id)->pluck('id')->all());
        $this->assertNotNull($this->repository->findUserSubscription($user->id, $mine->id));
        $this->assertNull($this->repository->findUserSubscription($user->id, $theirs->id));
    }

    public function test_the_resolution_message_is_saved(): void
    {
        $subscription = $this->repository->create(new SubscriptionData($this->error->id, null, 'guest@example.com', 'en'));

        $this->repository->saveResolutionMessage($subscription->id, 'Fixed!');

        $this->assertSame('Fixed!', $subscription->fresh()->resolution_message);
    }
}
