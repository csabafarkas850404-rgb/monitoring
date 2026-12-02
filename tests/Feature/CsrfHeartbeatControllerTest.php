<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A kliens oldali CSRF-token heartbeat (resources/js/app.js
 * initCsrfHeartbeat()) végpontja - lásd App\Http\Controllers\
 * CsrfHeartbeatController docblockja. Vendégként (login/register oldal)
 * is működnie kell, ez a legfontosabb dolog, amit ez a teszt lefed.
 */
class CsrfHeartbeatControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_call_the_heartbeat_endpoint(): void
    {
        $response = $this->get('/csrf-heartbeat');

        $response->assertOk();
        $response->assertJsonStructure(['token']);
    }

    public function test_the_returned_token_matches_the_session_csrf_token(): void
    {
        $response = $this->get('/csrf-heartbeat');

        $response->assertJson(['token' => csrf_token()]);
    }

    /**
     * Az MFA-kódot kérő oldalnak is friss CSRF-token kell - korábban az
     * EnsureMfaVerified a heartbeatre is 403-at adott (routes/web.php
     * withoutMiddleware).
     */
    public function test_an_admin_waiting_for_mfa_gets_a_fresh_token(): void
    {
        config(['mfa.enabled' => true]);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->getJson('/csrf-heartbeat');

        $response->assertOk();
        $response->assertJsonStructure(['token']);
    }

    /**
     * A felfüggesztett user a fellebbezés-űrlapot tölti ki - a heartbeat
     * korábban a fellebbezés-oldalra irányított át.
     */
    public function test_a_suspended_user_gets_a_fresh_token(): void
    {
        $user = User::factory()->create(['suspended_at' => now()]);

        $response = $this->actingAs($user)->getJson('/csrf-heartbeat');

        $response->assertOk();
        $response->assertJsonStructure(['token']);
    }
}
