<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ForgetsPresence;
use Tests\TestCase;

/**
 * Minden throttle-os útvonal saját számlálót kap (a "throttle:max,decay,
 * előtag" előtagja, lásd routes/web.php) - előtag nélkül a user (vagy az IP)
 * összes útvonala EGY számlálót használt, így pl. a heartbeat-ek elfogyasztották
 * a hosszú ablakú útvonalak (support report) limitjét.
 */
class ThrottleBucketsTest extends TestCase
{
    use ForgetsPresence, RefreshDatabase;

    /**
     * A heartbeat-kérések "presence:live:{id}" kulcsot hagynak a Redisben, ami
     * egy későbbi, azonos azonosítójú userrel dolgozó tesztet zavarna - lásd
     * Tests\Concerns\ForgetsPresence.
     */
    protected function tearDown(): void
    {
        $this->forgetPresence(...User::pluck('id')->all());

        parent::tearDown();
    }

    public function test_heartbeats_do_not_use_up_the_budget_of_a_long_window_route(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/support/report', [])->assertUnprocessable();

        // 90 mp-enként, 21 perc: korábban a 12. heartbeat-től 429 jött, és a
        // 2. support report is elakadt.
        for ($heartbeat = 0; $heartbeat < 14; $heartbeat++) {
            $this->travel(90)->seconds();
            $this->actingAs($user)->postJson('/presence/heartbeat')->assertOk();
        }

        $this->actingAs($user)->postJson('/support/report', [])->assertUnprocessable();
    }

    public function test_a_route_still_stops_at_its_own_limit(): void
    {
        $user = User::factory()->create();

        for ($report = 0; $report < 5; $report++) {
            $this->actingAs($user)->postJson('/support/report', [])->assertUnprocessable();
        }

        $this->actingAs($user)->postJson('/support/report', [])->assertTooManyRequests();
    }

    public function test_the_illustrated_avatar_choice_has_its_own_higher_budget(): void
    {
        $user = User::factory()->create();

        // A feltöltés/törlés kerete 10 kérés: az illusztrált avatar böngészése ezt nem fogyasztja el.
        for ($choice = 0; $choice < 15; $choice++) {
            $this->actingAs($user)->postJson('/profile/avatar/illustrated', [])->assertUnprocessable();
        }

        $this->actingAs($user)->postJson('/profile/avatar', [])->assertUnprocessable();
    }

    public function test_a_throttled_response_tells_when_to_retry(): void
    {
        $user = User::factory()->create();

        for ($report = 0; $report < 5; $report++) {
            $this->actingAs($user)->postJson('/support/report', [])->assertUnprocessable();
        }

        $retryAfter = (int) $this->actingAs($user)->postJson('/support/report', [])
            ->assertTooManyRequests()
            ->headers->get('Retry-After');

        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(3600, $retryAfter);
    }

    public function test_the_sms_routes_share_one_budget(): void
    {
        config(['login.methods.sms' => true]);
        $user = User::factory()->create();
        $this->withSession(['auth.password_confirmed_at' => time()]);

        for ($sms = 0; $sms < 3; $sms++) {
            $this->actingAs($user)->postJson('/account/phone', [])->assertUnprocessable();
        }
        for ($sms = 0; $sms < 2; $sms++) {
            $this->actingAs($user)->postJson('/login/phone', []);
        }

        $this->actingAs($user)->postJson('/account/phone', [])->assertTooManyRequests();
    }

    /**
     * A foglalt e-mail-címre adott hiba miatt a befejező űrlapok különben
     * korlátlan "regisztrálva van-e" lekérdezésre lennének használhatók.
     */
    public function test_the_registration_completion_forms_are_rate_limited(): void
    {
        foreach (['/register/phone/complete', '/register/social/complete'] as $path) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->post($path)->assertRedirect();
            }

            $this->post($path)->assertTooManyRequests();
        }
    }

    public function test_the_payment_checkouts_share_one_budget(): void
    {
        config(['services.stripe.one_time_payment_enabled' => true]);
        $user = User::factory()->create();

        for ($checkout = 0; $checkout < 5; $checkout++) {
            $this->actingAs($user)->post('/payment/one-time')->assertRedirect(route('billing.edit'));
        }
        for ($checkout = 0; $checkout < 5; $checkout++) {
            $this->actingAs($user)->post('/payment/subscription', ['plan' => 'standard'])->assertRedirect();
        }

        $this->actingAs($user)->post('/payment/event-invite-subscription', ['plan' => 'standard'])->assertTooManyRequests();
    }

    public function test_a_guests_password_reminders_do_not_block_registration(): void
    {
        for ($reminder = 0; $reminder < 5; $reminder++) {
            $this->postJson('/password/email', ['email' => 'nobody@example.com']);
        }

        $this->postJson('/password/email', ['email' => 'nobody@example.com'])->assertTooManyRequests();
        $this->postJson('/register', [])->assertUnprocessable();
    }

    public function test_a_burst_of_api_refreshes_does_not_block_api_logins_from_the_same_ip(): void
    {
        for ($refresh = 0; $refresh < 30; $refresh++) {
            $this->postJson('/api/v1/auth/refresh', ['refresh_token' => 'invalid'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => 'invalid'])->assertTooManyRequests();
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable();
    }
}
