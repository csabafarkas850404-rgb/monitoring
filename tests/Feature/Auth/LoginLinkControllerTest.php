<?php

namespace Tests\Feature\Auth;

use App\Enums\LoginMethod;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LoginLinkControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_requesting_a_link_emails_it_to_an_existing_user(): void
    {
        $user = User::factory()->create();

        $this->post('/login/link', ['email' => $user->email])
            ->assertRedirect('/login/link')
            ->assertSessionHas('status', __('auth.login_link.sent'));

        Notification::assertSentTo($user, LoginLinkNotification::class);
    }

    public function test_requesting_a_link_for_an_unknown_email_gives_the_same_response_without_sending_anything(): void
    {
        $this->post('/login/link', ['email' => 'nobody@example.com'])
            ->assertRedirect('/login/link')
            ->assertSessionHas('status', __('auth.login_link.sent'));

        Notification::assertNothingSent();
    }

    public function test_the_link_does_not_contain_the_email_address(): void
    {
        $user = User::factory()->create(['email' => 'link-privacy@example.com']);

        $this->assertStringNotContainsString('link-privacy', urldecode($this->requestLink($user)));
    }

    /**
     * Egy levelező előzetes link-ellenőrzése (GET) nem használhatja el a linket.
     */
    public function test_opening_the_link_shows_a_confirmation_without_logging_in_or_using_it_up(): void
    {
        $user = User::factory()->create();
        $link = $this->requestLink($user);

        $this->get($link)->assertOk()->assertSee($user->email);
        $this->get($link)->assertOk()->assertSee($user->email);

        $this->assertGuest();
    }

    public function test_confirming_the_link_logs_the_user_in_and_activates_an_unverified_account(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->requestLink($user);

        $this->post($link)->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_the_activation_notice_shows_in_the_email_and_on_the_confirmation_page_only_for_unverified_accounts(): void
    {
        $unverified = User::factory()->unverified()->create();
        $verified = User::factory()->create();

        $this->get($this->requestLink($unverified))->assertSee(__('auth.login_link.activates_on_login'));
        $this->get($this->requestLink($verified))->assertDontSee(__('auth.login_link.activates_on_login'));

        $this->assertStringContainsString(
            __('auth.login_link.email.activates'),
            $this->loginLinkMailText($unverified)
        );
        $this->assertStringNotContainsString(
            __('auth.login_link.email.activates'),
            $this->loginLinkMailText($verified)
        );
    }

    public function test_a_link_can_only_be_used_once(): void
    {
        $user = User::factory()->create();
        $link = $this->requestLink($user);

        $this->post($link);
        $this->post('/logout');
        $this->post($link)->assertRedirect($link);

        $this->assertGuest();
    }

    public function test_requesting_a_new_link_invalidates_the_previous_one(): void
    {
        config(['login.email_link.resend_seconds' => 0]);
        $user = User::factory()->create();
        $firstLink = $this->requestLink($user);
        $this->requestLink($user);

        $this->post($firstLink);

        $this->assertGuest();
    }

    public function test_an_expired_link_does_not_log_in(): void
    {
        $user = User::factory()->create();
        $link = $this->requestLink($user);

        $this->travel((int) config('login.email_link.ttl_minutes') + 1)->minutes();

        $this->get($link)->assertSee(__('auth.login_link.invalid'));
        $this->post($link);
        $this->assertGuest();
    }

    public function test_the_endpoints_return_404_when_the_method_is_switched_off(): void
    {
        config(['login.methods.email_link' => false]);

        $this->get('/login/link')->assertNotFound();
        $this->post('/login/link', ['email' => 'someone@example.com'])->assertNotFound();
        $this->get('/login')->assertDontSee(route('login.link'));
    }

    public function test_requesting_a_link_and_logging_in_with_it_are_audited(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);
        $link = $this->requestLink($user);

        $this->post($link);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login_link_sent'
            && $job->auditableId === (string) $user->id
            && $job->userId === null);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === LoginMethod::EmailLink->value);
    }

    public function test_using_an_already_used_link_is_audited(): void
    {
        $user = User::factory()->create();
        $link = $this->requestLink($user);
        $this->post($link);
        $this->post('/logout');
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->post($link);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login_link_invalid'
            && $job->auditableType === 'AuthEvent');
    }

    public function test_resending_emails_a_new_link_to_the_same_address_after_the_wait(): void
    {
        config(['login.email_link.resend_seconds' => 0]);
        $user = User::factory()->create();
        $this->requestLink($user);

        $response = $this->post('/login/link/resend');

        $response->assertRedirect('/login/link');
        $response->assertSessionHas('status', __('auth.login_link.sent'));
        Notification::assertSentToTimes($user, LoginLinkNotification::class, 2);
    }

    public function test_resending_within_the_wait_shows_the_remaining_seconds_without_sending(): void
    {
        config(['login.email_link.resend_seconds' => 60]);
        $this->freezeTime();
        $user = User::factory()->create();
        $this->requestLink($user);

        $response = $this->post('/login/link/resend');

        $response->assertSessionHasErrors(['email' => __('auth.login_link.resend_wait', ['seconds' => 60])]);
        Notification::assertSentToTimes($user, LoginLinkNotification::class, 1);
    }

    public function test_resending_without_a_requested_address_returns_to_the_form(): void
    {
        $response = $this->post('/login/link/resend');

        $response->assertRedirect('/login/link');
        Notification::assertNothingSent();
    }

    public function test_changing_the_address_returns_to_the_empty_form(): void
    {
        $user = User::factory()->create();
        $this->requestLink($user);
        $this->get('/login/link')->assertSee(__('auth.login_link.check_inbox_title'));

        $this->post('/login/link/reset')->assertRedirect('/login/link');

        $this->get('/login/link')
            ->assertSee('name="email"', false)
            ->assertDontSee(__('auth.login_link.check_inbox_title'));
    }

    private function loginLinkMailText(User $user): string
    {
        $notification = Notification::sent($user, LoginLinkNotification::class)->first();

        return (string) $notification->toMail($user)->render();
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
}
