<?php

namespace Tests\Feature;

use App\Listeners\RecordSessionLoginTime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lásd App\Http\Middleware\EnsureSessionIsCurrent és
 * App\Listeners\RecordSessionLoginTime.
 */
class EnsureSessionIsCurrentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_session_that_logged_in_before_the_invalidation_is_logged_out(): void
    {
        $user = $this->userWithInvalidatedSessions();

        $response = $this->actingAs($user)
            ->withSession([RecordSessionLoginTime::SESSION_KEY => now()->subMinute()->getTimestamp()])
            ->get('/account');

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_session_without_a_recorded_login_time_is_logged_out_after_an_invalidation(): void
    {
        $user = $this->userWithInvalidatedSessions();

        $this->actingAs($user)->get('/account')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_a_session_that_logged_in_after_the_invalidation_stays_logged_in(): void
    {
        $user = $this->userWithInvalidatedSessions();
        $this->travel(1)->minutes();

        $this->actingAs($user)
            ->withSession([RecordSessionLoginTime::SESSION_KEY => now()->getTimestamp()])
            ->get('/account');

        $this->assertAuthenticatedAs($user);
    }

    /**
     * A bevezetés előtti sessionökben nincs belépési idő - ezek nem
     * érvénytelenített fióknál élve maradnak.
     */
    public function test_a_session_of_a_never_invalidated_account_stays_logged_in_without_a_recorded_login_time(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account');

        $this->assertAuthenticatedAs($user);
    }

    public function test_logging_in_records_the_login_time_in_the_session(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertSame(now()->getTimestamp(), session(RecordSessionLoginTime::SESSION_KEY));
    }

    private function userWithInvalidatedSessions(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['sessions_invalidated_at' => now()])->save();

        return $user;
    }
}
