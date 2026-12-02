<?php

namespace Tests\Feature;

use App\Contracts\SubscriptionRepository;
use App\DTOs\SubscriptionData;
use App\Exceptions\AccountDeletionInProgressException;
use App\Exceptions\AppleTokenRevocationException;
use App\Jobs\DeleteUserDynamoDataJob;
use App\Jobs\RedactUserAuditTrailJob;
use App\Models\ErrorSubscription;
use App\Models\Profile;
use App\Models\ReportedError;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\AccountDeletionService;
use App\Services\Social\AppleAuthService;
use App\Services\UserCacheClearingService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Stripe\Collection as StripeCollection;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Az előfizetés lemondása (Subscription::cancelNow()) a konténerbe kötött
 * StripeClient-dublőrön megy (mint a SuspensionBillingTest-ben), valós
 * Stripe-hívás nincs.
 */
class AccountDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(string $status = 'active'): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_delete']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_delete_1',
            'stripe_status' => $status,
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);

        return $user;
    }

    /**
     * @param  list<array{id: string, status: string}>  $liveInStripe  a Stripe szerint a vevőhöz tartozó (nem lemondott) előfizetések
     */
    private function fakeStripeSubscriptions(array $liveInStripe = []): MockInterface
    {
        $subscriptions = Mockery::spy();
        $subscriptions->shouldReceive('cancel')->andReturn((object) [])->byDefault();
        $subscriptions->shouldReceive('all')->andReturn(StripeCollection::constructFrom([
            'object' => 'list',
            'has_more' => false,
            'data' => array_map(fn (array $subscription) => ['object' => 'subscription', ...$subscription], $liveInStripe),
        ]))->byDefault();
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $subscriptions;
    }

    /**
     * Törléskor nincs visszatérítés (a törvényi elállást a törlés ELŐTT kell
     * beadni) - az előfizetés azonnal, arányos jóváírás nélkül megszűnik,
     * különben a törölt fiókot a Stripe tovább terhelné.
     */
    public function test_delete_account_cancels_an_active_subscription_immediately_without_proration(): void
    {
        Queue::fake();
        $user = $this->subscriber();
        $stripe = $this->fakeStripeSubscriptions();

        app(AccountDeletionService::class)->deleteAccount($user);

        $stripe->shouldHaveReceived('cancel')->once()->with('sub_delete_1', ['prorate' => false]);
        $this->assertFalse($user->fresh()->subscription('default')->valid());
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    /**
     * A sikertelen megújítás utáni (past_due) előfizetés nem érvényes, de a
     * Stripe tovább próbálja beszedni a nyitott számláját - korábban a törölt
     * fiók kártyáját is terhelte.
     *
     * @return array<string, array{0: string}>
     */
    public static function liveButInvalidStatuses(): array
    {
        return [
            'past due' => ['past_due'],
            'unpaid' => ['unpaid'],
            'incomplete' => ['incomplete'],
        ];
    }

    #[DataProvider('liveButInvalidStatuses')]
    public function test_delete_account_cancels_a_subscription_stripe_could_still_charge(string $status): void
    {
        Queue::fake();
        $user = $this->subscriber($status);
        $stripe = $this->fakeStripeSubscriptions();

        app(AccountDeletionService::class)->deleteAccount($user);

        $stripe->shouldHaveReceived('cancel')->once()->with('sub_delete_1', ['prorate' => false]);
        $this->assertTrue($user->subscriptions()->sole()->ended());
    }

    /**
     * Egy el nem jutott webhook miatt a helyi táblából hiányzó, de a Stripe-ban
     * élő előfizetés is megszűnik.
     */
    public function test_delete_account_cancels_a_live_stripe_subscription_missing_from_the_local_table(): void
    {
        Queue::fake();
        $user = $this->subscriber('canceled');
        $user->subscriptions()->update(['ends_at' => now()->subDay()]);
        $stripe = $this->fakeStripeSubscriptions([['id' => 'sub_not_synced', 'status' => 'active']]);

        app(AccountDeletionService::class)->deleteAccount($user);

        $stripe->shouldHaveReceived('all')->with(['customer' => 'cus_delete', 'limit' => 100]);
        $stripe->shouldHaveReceived('cancel')->once()->with('sub_not_synced', ['prorate' => false]);
    }

    public function test_delete_account_leaves_an_already_ended_subscription_alone(): void
    {
        Queue::fake();
        $user = $this->subscriber('canceled');
        $user->subscriptions()->update(['ends_at' => now()->subDay()]);
        $stripe = $this->fakeStripeSubscriptions();

        app(AccountDeletionService::class)->deleteAccount($user);

        $stripe->shouldNotHaveReceived('cancel');
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_delete_account_removes_the_uploaded_avatar_file(): void
    {
        Queue::fake();
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();
        Storage::disk(Profile::AVATAR_DISK)->put('avatars/delete-me.webp', 'image');
        $user->profile->forceFill(['avatar_path' => 'avatars/delete-me.webp'])->save();

        app(AccountDeletionService::class)->deleteAccount($user);

        Storage::disk(Profile::AVATAR_DISK)->assertMissing('avatars/delete-me.webp');
        $this->assertNull($user->profile->fresh()->avatar_path);
    }

    public function test_delete_account_anonymizes_and_soft_deletes_the_user(): void
    {
        // Az anonimizált név az aktuális nyelven kerül mentésre - a teszt a
        // magyar szöveget várja, a .env APP_LOCALE-jától függetlenül.
        app()->setLocale('hu');
        Queue::fake();

        $user = User::factory()->create(['name' => 'Teszt Elek', 'email' => 'teszt.elek@example.com']);
        $user->setVerifiedPhone('+36301234567');
        $user->forceFill([
            'pending_email' => 'uj.cim@example.com',
            'mfa_totp_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_totp_confirmed_at' => now(),
        ])->save();
        $userId = $user->id;

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSoftDeleted('users', ['id' => $userId]);

        $anonymized = User::withTrashed()->find($userId);
        $this->assertSame('Törölt felhasználó', $anonymized->name);
        $this->assertSame("deleted-{$userId}@deleted.local", $anonymized->email);
        $this->assertNull($anonymized->pending_email);
        $this->assertNull($anonymized->mfa_totp_secret);
        $this->assertNull($anonymized->mfa_totp_confirmed_at);
        $this->assertNull($anonymized->password);
        $this->assertNull($anonymized->phone);
        $this->assertNull($anonymized->phone_hash);
        $this->assertNull($anonymized->profile->gender);
        $this->assertNull($anonymized->profile->birthdate);
    }

    private function userWithAppleToken(): User
    {
        $user = User::factory()->withoutPassword()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub-1', 'refresh_token' => 'apple-refresh-1', 'refresh_token_client_id' => 'hu.booker.app']);

        return $user;
    }

    public function test_delete_account_revokes_the_stored_apple_refresh_token(): void
    {
        Queue::fake();
        $user = $this->userWithAppleToken();
        $this->mock(AppleAuthService::class)->shouldReceive('revokeAllFor')->once()->with(Mockery::on(fn (User $argument): bool => $argument->is($user)));

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_a_failed_apple_revocation_aborts_the_deletion_before_anything_changes(): void
    {
        Queue::fake();
        $user = $this->userWithAppleToken();
        $this->mock(AppleAuthService::class)->shouldReceive('revokeAllFor')->once()->andThrow(new AppleTokenRevocationException('Apple nem elérhető'));

        try {
            app(AccountDeletionService::class)->deleteAccount($user);
            $this->fail('A visszavonás hibája megszakítja a törlést.');
        } catch (AppleTokenRevocationException) {
            // Várt.
        }

        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
        $this->assertSame(1, SocialAccount::where('user_id', $user->id)->count());
        Queue::assertNotPushed(DeleteUserDynamoDataJob::class);
    }

    public function test_a_failing_post_commit_step_does_not_skip_the_remaining_ones(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->mock(UserLocationService::class)->shouldReceive('clearLocation')->once()->andThrow(new RuntimeException('Postgres nem elérhető'));
        $this->mock(UserCacheClearingService::class)->shouldReceive('clear')->once();

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        Queue::assertPushed(DeleteUserDynamoDataJob::class);
        Queue::assertPushed(RedactUserAuditTrailJob::class);
    }

    public function test_a_second_deletion_of_the_same_account_is_rejected_while_the_first_runs(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $lock = Cache::lock('account_deletion:'.$user->id, 60);
        $this->assertTrue($lock->get());

        try {
            app(AccountDeletionService::class)->deleteAccount($user);
            $this->fail('A párhuzamos törlés nem futhat le.');
        } catch (AccountDeletionInProgressException) {
            // Várt.
        } finally {
            $lock->release();
        }

        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
        Queue::assertNotPushed(DeleteUserDynamoDataJob::class);
    }

    public function test_deleting_an_already_deleted_account_does_nothing(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $service = app(AccountDeletionService::class);
        $service->deleteAccount($user);

        $service->deleteAccount($user->fresh() ?? User::withTrashed()->findOrFail($user->id));

        Queue::assertPushed(DeleteUserDynamoDataJob::class, 1);
    }

    public function test_delete_account_removes_social_accounts(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
        ]);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertDatabaseCount('social_accounts', 0);
    }

    /**
     * Egy félúton elhasaló lépés nem hagyhat félig törölt fiókot: a már
     * lefutott MySQL-írások visszagördülnek, és a DynamoDB-takarító job
     * sem indul el.
     */
    public function test_a_failing_step_rolls_back_the_deletion_and_dispatches_no_cleanup_job(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'still-here@example.test']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-rollback']);
        $this->mock(UserSafetyService::class)->shouldReceive('removeBlocksOf')->andThrow(new RuntimeException('DB connection lost'));

        try {
            app(AccountDeletionService::class)->deleteAccount($user);
            $this->fail('A törlésnek el kellett volna hasalnia.');
        } catch (RuntimeException) {
        }

        $this->assertDatabaseCount('social_accounts', 1);
        $this->assertSame('still-here@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->deleted_at);
        Queue::assertNotPushed(DeleteUserDynamoDataJob::class);
    }

    /**
     * A jelszó-visszaállító token sora a valódi e-mail-címet tárolja - a
     * törölt fióknál nem maradhat meg.
     */
    public function test_delete_account_removes_a_pending_password_reset_token(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'reset-me@example.test']);
        Password::broker()->createToken($user);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'reset-me@example.test']);
    }

    public function test_delete_account_removes_the_stored_location(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertNull(UserLocation::find($user->id));
    }

    public function test_delete_account_dispatches_the_dynamo_cleanup_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        app(AccountDeletionService::class)->deleteAccount($user);

        Queue::assertPushed(DeleteUserDynamoDataJob::class, fn (DeleteUserDynamoDataJob $job) => $job->userId === $user->id);
    }

    public function test_a_deleted_user_can_no_longer_be_found_by_default_queries(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $userId = $user->id;

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertNull(User::find($userId));
    }

    /**
     * A hibaoldali feliratkozás e-mail-címet tárol, és a hiba lezárásakor levél megy rá - a
     * törölt fióknál nem maradhat meg (a user_id-n nincs idegen kulcs, ami törölné).
     */
    public function test_delete_account_removes_the_users_error_subscriptions(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'feliratkozo@example.com']);
        $error = ReportedError::create(['signature' => 'sig-delete', 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'OPEN']);
        $own = ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => $user->id, 'email' => 'masik.cim@example.com', 'locale' => 'hu']);
        $asGuest = ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'Feliratkozo@Example.com', 'locale' => 'hu']);
        $someoneElse = ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'mas@example.com', 'locale' => 'hu']);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertModelMissing($own);
        $this->assertModelMissing($asGuest);
        $this->assertModelExists($someoneElse);
    }

    public function test_delete_account_removes_guest_error_subscriptions_stored_with_a_mixed_case_email(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'Mixed.Delete@Example.com']);
        $error = ReportedError::create(['signature' => 'sig-delete-mixed', 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'OPEN']);
        $guest = app(SubscriptionRepository::class)->create(new SubscriptionData($error->id, null, 'MIXED.delete@EXAMPLE.com', 'hu'));
        $someoneElse = ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'mas@example.com', 'locale' => 'hu']);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertModelMissing($guest);
        $this->assertModelExists($someoneElse);
    }
}
