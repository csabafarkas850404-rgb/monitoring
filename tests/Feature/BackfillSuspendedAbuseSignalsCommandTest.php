<?php

namespace Tests\Feature;

use App\Enums\AbuseSignalKind;
use App\Models\AbuseBlocklistEntry;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use App\Services\AbuseSignalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Stripe\Collection;
use Stripe\Exception\ApiConnectionException;
use Stripe\PaymentMethod;
use Stripe\StripeClient;
use Tests\TestCase;

class BackfillSuspendedAbuseSignalsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function suspendedUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['suspended_at' => now()])->save();

        return $user;
    }

    public function test_it_copies_the_email_and_stored_signals_of_suspended_users_to_the_ban_list(): void
    {
        $suspended = $this->suspendedUser(['email' => 'regi.tiltott@example.com']);
        app(AbuseSignalService::class)->record($suspended, AbuseSignalKind::Phone, '+36301111111');
        User::factory()->create(['email' => 'rendes@example.com']);

        $this->artisan('abuse:backfill-suspended')
            ->expectsOutputToContain('Felfüggesztett fiók: 1.')
            ->expectsOutputToContain('Új tiltott bejegyzés: 2.')
            ->assertSuccessful();

        $blocklist = app(AbuseBlocklistService::class);
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Email, 'regi.tiltott@example.com'));
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Phone, '+36301111111'));
        $this->assertFalse($blocklist->isBanned(AbuseSignalKind::Email, 'rendes@example.com'));
    }

    public function test_it_also_bans_the_current_verified_phone_of_a_suspended_user(): void
    {
        $user = $this->suspendedUser();
        $user->setVerifiedPhone('+36304445566');
        $user->save();

        $this->artisan('abuse:backfill-suspended')->assertSuccessful();

        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, '+36304445566'));
    }

    public function test_it_is_idempotent(): void
    {
        $this->suspendedUser();

        $this->artisan('abuse:backfill-suspended')->assertSuccessful();
        $this->artisan('abuse:backfill-suspended')->expectsOutputToContain('Új tiltott bejegyzés: 0.')->assertSuccessful();

        $this->assertSame(1, AbuseBlocklistEntry::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->suspendedUser();

        $this->artisan('abuse:backfill-suspended', ['--dry-run' => true])
            ->expectsOutputToContain('Próbafutás')
            ->assertSuccessful();

        $this->assertSame(0, AbuseBlocklistEntry::count());
    }

    public function test_it_ignores_users_who_are_not_suspended(): void
    {
        User::factory()->create();

        $this->artisan('abuse:backfill-suspended')->expectsOutputToContain('Felfüggesztett fiók: 0.')->assertSuccessful();

        $this->assertSame(0, AbuseBlocklistEntry::count());
    }

    public function test_with_stripe_it_adds_the_attached_card_fingerprints(): void
    {
        $user = $this->suspendedUser(['stripe_id' => 'cus_backfill']);
        $this->fakeStripePaymentMethods([PaymentMethod::constructFrom(['id' => 'pm_1', 'card' => ['fingerprint' => 'fp_old_banned_card']])]);

        $this->artisan('abuse:backfill-suspended', ['--with-stripe' => true])
            ->expectsOutputToContain('kártya-ujjlenyomat: 1.')
            ->assertSuccessful();

        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Card, 'fp_old_banned_card'));
        $this->assertSame(1, $user->abuseSignals()->count());
    }

    public function test_a_stripe_error_for_one_user_does_not_stop_the_backfill(): void
    {
        $this->suspendedUser(['email' => 'stripe.hibas@example.com', 'stripe_id' => 'cus_broken']);
        $paymentMethods = Mockery::mock();
        $paymentMethods->shouldReceive('all')->andThrow(new ApiConnectionException('timeout'));
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->paymentMethods = $paymentMethods;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $this->artisan('abuse:backfill-suspended', ['--with-stripe' => true])->assertSuccessful();

        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Email, 'stripe.hibas@example.com'));
    }

    /**
     * @param  list<PaymentMethod>  $methods
     */
    private function fakeStripePaymentMethods(array $methods): void
    {
        $paymentMethods = Mockery::mock();
        $paymentMethods->shouldReceive('all')->andReturn(Collection::constructFrom(['data' => $methods]));
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->paymentMethods = $paymentMethods;
        $this->app->bind(StripeClient::class, fn () => $stripe);
    }
}
