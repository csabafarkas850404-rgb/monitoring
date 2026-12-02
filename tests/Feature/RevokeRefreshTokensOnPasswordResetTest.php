<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * App\Listeners\RevokeRefreshTokensOnPasswordReset - az "elfelejtett
 * jelszó" folyamat az API-s bejelentkezéseket is kijelentkezteti.
 */
class RevokeRefreshTokensOnPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_password_reset_revokes_the_users_api_refresh_tokens(): void
    {
        $user = User::factory()->create();
        $otherUsersToken = app(RefreshTokenService::class)->issue(User::factory()->create());
        app(RefreshTokenService::class)->issue($user);

        $this->post('/password/reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ])->assertRedirect('/home');

        $this->assertDatabaseMissing('refresh_tokens', ['user_id' => $user->id]);
        $this->assertDatabaseHas('refresh_tokens', ['family_id' => $otherUsersToken->familyId]);
    }
}
