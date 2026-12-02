<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ResetPasswordActivatesAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_activates_a_previously_unverified_account(): void
    {
        $user = User::factory()->unverified()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);

        $response->assertRedirect('/home');
        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('New-password-123', $user->password));
    }

    public function test_a_password_reset_is_confirmed_to_the_account_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);

        Notification::assertSentTo($user, PasswordChangedNotification::class);
    }

    public function test_password_reset_does_not_change_verification_timestamp_of_an_already_verified_account(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()->subDays(5)]);
        $originalVerifiedAt = $user->email_verified_at;
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);

        $user->refresh();

        $this->assertTrue($user->email_verified_at->equalTo($originalVerifiedAt));
    }

    public function test_password_reset_logs_out_the_other_web_sessions_of_an_already_verified_account(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ])->assertRedirect('/home');

        $this->assertTrue($user->fresh()->sessions_invalidated_at->equalTo(now()));
        $this->get('/home');
        $this->assertAuthenticatedAs($user);
    }
}
