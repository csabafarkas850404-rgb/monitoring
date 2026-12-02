<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A ForgotPasswordController::validateEmail() felülírásának tesztje - a
 * captcha (App\Rules\Turnstile) hozzáadása nem törhet el semmit, amíg nincs
 * beállítva Cloudflare kulcs, és tényleg blokkolnia kell, ha be van
 * állítva, de a beküldött token érvénytelen.
 */
class ForgotPasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_is_sent_without_a_captcha_field_when_turnstile_is_not_configured(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->post('/password/email', ['email' => $user->email]);

        $response->assertSessionHas('status');
    }

    public function test_reset_link_request_is_blocked_when_turnstile_is_configured_and_the_token_is_invalid(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false]),
        ]);
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->post('/password/email', [
            'email' => $user->email,
            'cf-turnstile-response' => 'invalid-token',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_reset_link_request_is_blocked_for_a_known_bot_user_agent(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->withHeader('User-Agent', 'curl/7.68.0')
            ->post('/password/email', ['email' => $user->email]);

        $response->assertForbidden();
    }

    public function test_reset_link_request_is_rate_limited(): void
    {
        Cache::flush();
        Notification::fake();
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/password/email', ['email' => $user->email]);
        }

        $response = $this->post('/password/email', ['email' => $user->email]);

        $response->assertStatus(429);
    }
}
