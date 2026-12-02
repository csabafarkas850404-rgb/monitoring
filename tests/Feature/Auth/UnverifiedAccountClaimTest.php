<?php

namespace Tests\Feature\Auth;

use App\Enums\LoginMethod;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Services\RefreshTokenService;
use App\Services\UnverifiedAccountClaimService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Aktiválatlan fiók átvétele belépő linkkel vagy jelszó-visszaállítással -
 * lásd App\Services\UnverifiedAccountClaimService.
 */
class UnverifiedAccountClaimTest extends TestCase
{
    use RefreshDatabase;

    private const string NEW_PASSWORD = 'New-password-123';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_logging_in_with_a_link_to_an_unverified_account_removes_its_other_sign_in_methods(): void
    {
        $user = $this->userWithEverySignInMethod(verified: false);
        $previousRememberToken = $user->remember_token;

        $this->post($this->requestLink($user))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertSessionHasNotice();
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertNull($user->phone_hash);
        $this->assertNull($user->pending_email);
        $this->assertNotSame($previousRememberToken, $user->remember_token);
        $this->assertSame(0, SocialAccount::where('user_id', $user->id)->count());
        $this->assertSame(0, RefreshToken::where('user_id', $user->id)->count());
    }

    public function test_the_claiming_session_stays_logged_in_after_the_other_sessions_are_invalidated(): void
    {
        $user = $this->userWithEverySignInMethod(verified: false);

        $this->post($this->requestLink($user));
        $this->get('/account');

        $this->assertAuthenticatedAs($user);
    }

    public function test_logging_in_with_a_link_to_a_verified_account_keeps_its_sign_in_methods(): void
    {
        $user = $this->userWithEverySignInMethod(verified: true);

        $this->post($this->requestLink($user))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has(UnverifiedAccountClaimService::NOTICE_SESSION_KEY));
        $user->refresh();
        $this->assertNotNull($user->password);
        $this->assertNotNull($user->phone_hash);
        $this->assertNull($user->sessions_invalidated_at);
        $this->assertSame(2, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_resetting_the_password_of_an_unverified_account_keeps_only_the_new_password(): void
    {
        $user = $this->userWithEverySignInMethod(verified: false);

        $this->resetPassword($user)->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertSessionHasNotice();
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNull($user->phone_hash);
        $this->assertSame(0, SocialAccount::where('user_id', $user->id)->count());
        $this->assertSame(0, RefreshToken::where('user_id', $user->id)->count());
    }

    public function test_resetting_the_password_of_an_unverified_account_with_only_a_password_shows_no_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->resetPassword($user)->assertRedirect('/home');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertFalse(session()->has(UnverifiedAccountClaimService::NOTICE_SESSION_KEY));
    }

    public function test_the_claim_is_audited_with_the_removed_sign_in_methods(): void
    {
        $user = $this->userWithEverySignInMethod(verified: false);
        $link = $this->requestLink($user);
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->post($link);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'unverified_account_claimed'
            && $job->newValues === ['via' => 'email_link', 'removed_sign_in_methods' => ['password', 'phone', 'google', 'facebook']]);
    }

    public function test_the_notice_is_shown_once_on_the_next_rendered_page(): void
    {
        $this->withSession([UnverifiedAccountClaimService::NOTICE_SESSION_KEY => __('auth.claim.sign_in_methods_removed')]);

        $this->get('/login')->assertSee(__('auth.claim.sign_in_methods_removed'));
        $this->get('/login')->assertDontSee(__('auth.claim.sign_in_methods_removed'));
    }

    /**
     * Félúton elhasaló átvétel után a regisztráló belépési módjainak egy
     * része sem tűnhet el: vagy mind törlődik, vagy egyik sem.
     */
    public function test_a_failing_claim_keeps_every_sign_in_method(): void
    {
        $user = $this->userWithEverySignInMethod(verified: false);
        $this->mock(RefreshTokenService::class)->shouldReceive('revokeAllForUser')->andThrow(new RuntimeException('DB connection lost'));

        try {
            app(UnverifiedAccountClaimService::class)->claim($user, LoginMethod::EmailLink);
            $this->fail('Az átvételnek el kellett volna hasalnia.');
        } catch (RuntimeException) {
        }

        $user = $user->fresh();
        $this->assertNotNull($user->password);
        $this->assertNotNull($user->phone_hash);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(2, SocialAccount::where('user_id', $user->id)->count());
    }

    private function userWithEverySignInMethod(bool $verified): User
    {
        $user = $verified ? User::factory()->create() : User::factory()->unverified()->create();
        $user->setVerifiedPhone('+36301234567');
        $user->forceFill(['pending_email' => 'pending@example.com'])->save();

        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'facebook-123']);
        RefreshToken::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function assertSessionHasNotice(): void
    {
        $this->assertSame(__('auth.claim.sign_in_methods_removed'), session(UnverifiedAccountClaimService::NOTICE_SESSION_KEY));
    }

    private function requestLink(User $user): string
    {
        $this->post('/login/link', ['email' => $user->email]);

        $url = null;
        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) use (&$url): bool {
            $url = $notification->url;

            return true;
        });

        return $url;
    }

    private function resetPassword(User $user): TestResponse
    {
        return $this->post('/password/reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);
    }
}
