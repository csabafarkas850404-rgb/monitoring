<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Az aláírt megerősítő link csak a linkben szereplő fiókkal belépve aktivál -
 * lásd App\Http\Controllers\Auth\VerificationController::verify().
 */
class VerifyEmailLinkTest extends TestCase
{
    use RefreshDatabase;

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => $hash ?? sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_the_logged_in_owner_is_verified_by_the_link(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get($this->verificationUrl($user));

        $response->assertRedirect('/home');
        $response->assertSessionHas('success', __('auth.verify_email.verified'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_guest_is_sent_to_login_without_verifying(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $response = $this->get($url);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('info', __('auth.verify_email.login_to_verify'));
        $response->assertSessionHas('url.intended', $url);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertGuest();
    }

    public function test_logging_in_after_the_redirect_returns_to_the_link_and_verifies(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);
        $this->get($url);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertRedirect('/home');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_link_does_not_verify_when_another_account_is_logged_in(): void
    {
        $target = User::factory()->unverified()->create();
        $other = User::factory()->create();

        $response = $this->actingAs($other)->get($this->verificationUrl($target));

        $response->assertRedirect('/home');
        $response->assertSessionHas('error', __('auth.verify_email.wrong_account'));
        $this->assertFalse($target->fresh()->hasVerifiedEmail());
        $this->assertAuthenticatedAs($other);
    }

    public function test_wrong_hash_is_forbidden_and_does_not_verify(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user, sha1('other@example.com')))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unsigned_link_is_forbidden(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('verification.verify', ['id' => $user->getKey(), 'hash' => sha1($user->email)]))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
