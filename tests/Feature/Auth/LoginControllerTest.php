<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A LoginController::validateLogin() felülírásának tesztje - a captcha
 * (App\Rules\Turnstile) hozzáadása nem törhet el semmit, amíg nincs
 * beállítva Cloudflare kulcs, és tényleg blokkolnia kell, ha be van
 * állítva, de a beküldött token érvénytelen.
 */
class LoginControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_succeeds_without_a_captcha_field_when_turnstile_is_not_configured(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_blocked_when_turnstile_is_configured_and_the_token_is_invalid(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false]),
        ]);
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'cf-turnstile-response' => 'invalid-token',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    public function test_login_is_blocked_when_turnstile_is_configured_and_the_token_is_missing(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake();
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    public function test_login_is_blocked_for_a_known_bot_user_agent(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeader('User-Agent', 'curl/7.68.0')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
    }

    /**
     * A ThrottlesLogins (lásd LoginController) sikeres kizárás esetén NEM
     * egy 429-es API-választ ad, hanem - mivel ez egy sima (nem JSON-t váró)
     * form-post - a szokásos session-alapú redirect+hibaüzenet mintát
     * követi (ValidationException::status(429) csak "wantsJson()" esetén
     * érvényesül ténylegesen a válasz HTTP-státuszán).
     */
    public function test_login_is_rate_limited_after_too_many_failed_attempts(): void
    {
        Cache::flush();
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_per_ip_across_different_emails(): void
    {
        Cache::flush();

        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['email' => "ismeretlen{$i}@example.com", 'password' => 'wrong-password'])
                ->assertStatus(302);
        }

        $this->post('/login', ['email' => 'ismeretlen31@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }
}
