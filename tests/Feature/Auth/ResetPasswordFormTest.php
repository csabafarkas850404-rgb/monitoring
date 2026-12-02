<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A visszaállító link a user email címét csak titkosítva hordozza
 * (encrypted_email), és ebből a ResetPasswordController::showResetForm()
 * előre kitölti a form email mezőjét.
 */
class ResetPasswordFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_prefills_the_email_without_exposing_it_in_the_url(): void
    {
        $user = User::factory()->create(['email' => 'reset-prefill@example.com']);

        $resetUrl = (new ResetPasswordQueued('test-token'))->toMail($user)->viewData['url'];

        $this->assertStringNotContainsString('reset-prefill', urldecode($resetUrl));

        $this->get($resetUrl)
            ->assertOk()
            ->assertSee('value="reset-prefill@example.com"', false);
    }

    public function test_an_invalid_encrypted_email_leaves_the_email_field_empty(): void
    {
        $this->get('/password/reset/test-token?encrypted_email=tampered')
            ->assertOk()
            ->assertSee('name="email" value=""', false);
    }
}
