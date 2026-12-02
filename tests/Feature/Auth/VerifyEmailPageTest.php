<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A /email/verify oldal (aki még nem aktiválta a fiókját) fel kell hogy
 * hívja a figyelmet arra, hogy elfelejtett jelszó igényléssel is aktiválható
 * a fiók - lásd App\Http\Controllers\Auth\ResetPasswordController::
 * resetPassword() és ResetPasswordActivatesAccountTest.
 */
class VerifyEmailPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_mentions_password_reset_as_a_fallback_activation_method(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertSee(__('auth.verify_email.not_found_in_spam'));
        $response->assertSee(route('password.request'), false);
    }
}
