<?php

namespace Tests\Feature;

use App\Mail\ExpirationReminder;
use App\Models\Expiration;
use App\Support\TlsCertificateInspector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

class CheckExpirationsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('expirations.notify_days_before', [14, 7]);
        config()->set('expirations.tls_hosts', []);
        config()->set('mail.error_addresses', ['ops@example.com']);
    }

    public function test_it_reminds_once_at_14_and_once_at_7_days_before_expiry(): void
    {
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-10-01'));
        $expiration = Expiration::factory()->create(['expires_on' => '2026-10-15']);
        Expiration::factory()->create(['expires_on' => '2026-12-01']);

        $this->artisan('expirations:check')->assertSuccessful();
        $this->artisan('expirations:check')->assertSuccessful();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(ExpirationReminder::class, fn (ExpirationReminder $mail): bool => $mail->hasTo('ops@example.com')
            && count($mail->items) === 1
            && $mail->items[0]['name'] === $expiration->name
            && $mail->items[0]['days_left'] === 14);

        $this->travelTo(CarbonImmutable::parse('2026-10-08'));
        $this->artisan('expirations:check')->assertSuccessful();
        $this->artisan('expirations:check')->assertSuccessful();

        Mail::assertQueuedCount(2);
    }

    public function test_renewing_an_item_restarts_its_reminders(): void
    {
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-10-01'));
        $expiration = Expiration::factory()->create(['expires_on' => '2026-10-05']);

        $this->artisan('expirations:check')->assertSuccessful();
        $this->assertSame([14, 7], $expiration->fresh()->notified_days_before);

        $expiration->fresh()->update(['expires_on' => '2027-10-05']);
        $this->assertSame([], $expiration->fresh()->notified_days_before);

        $this->travelTo(CarbonImmutable::parse('2027-09-25'));
        $this->artisan('expirations:check')->assertSuccessful();

        Mail::assertQueuedCount(2);
    }

    public function test_nothing_is_marked_as_sent_without_recipients(): void
    {
        Mail::fake();
        config()->set('mail.error_addresses', []);
        $expiration = Expiration::factory()->expiringInDays(3)->create();

        $this->artisan('expirations:check')->assertSuccessful();

        Mail::assertNothingQueued();
        $this->assertSame([], $expiration->fresh()->notified_days_before ?? []);
    }

    public function test_it_keeps_the_tls_certificate_expiry_up_to_date(): void
    {
        Mail::fake();
        config()->set('expirations.tls_hosts', ['monitoring.example.com', 'down.example.com']);
        $this->mock(TlsCertificateInspector::class, function (MockInterface $mock): void {
            $mock->shouldReceive('expiresAt')->with('monitoring.example.com')->andReturn(CarbonImmutable::parse('2027-01-31'));
            $mock->shouldReceive('expiresAt')->with('down.example.com')->andReturnNull();
        });

        $this->artisan('expirations:check')
            ->expectsOutputToContain('down.example.com')
            ->assertSuccessful();
        $this->artisan('expirations:check')->assertSuccessful();

        $expiration = Expiration::sole();
        $this->assertSame('tls:monitoring.example.com', $expiration->auto_key);
        $this->assertSame('2027-01-31', $expiration->expires_on->toDateString());
    }
}
