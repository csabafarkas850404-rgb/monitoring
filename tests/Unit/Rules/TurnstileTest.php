<?php

namespace Tests\Unit\Rules;

use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    /**
     * A hibaágak Log::warning()-ot írnak, amit az error-reporter a
     * logged_events táblába ment - adatbázis-izoláció nélkül ez MySQL-en
     * (a CI-ban) átszivárogna a későbbi tesztekbe.
     */
    use RefreshDatabase;

    private function fails(mixed $value): bool
    {
        $failed = false;

        (new Turnstile)->validate('cf-turnstile-response', $value, function () use (&$failed) {
            $failed = true;
        });

        return $failed;
    }

    public function test_it_passes_without_calling_cloudflare_when_no_secret_key_is_configured(): void
    {
        config(['services.turnstile.secret_key' => null]);
        Http::fake();

        $this->assertFalse($this->fails(null));
        $this->assertFalse($this->fails('anything'));
        Http::assertNothingSent();
    }

    /**
     * Élesben a hiányzó kulcs captcha nélküli belépést jelent - óránként
     * egyszer jelezzük, de a kérést nem utasítjuk el.
     */
    public function test_a_missing_secret_key_in_production_is_reported_once_without_blocking_the_request(): void
    {
        Exceptions::fake();
        Cache::flush();
        config(['services.turnstile.secret_key' => null]);
        $this->app['env'] = 'production';

        $this->assertFalse($this->fails(null));
        $this->assertFalse($this->fails(null));

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'TURNSTILE_SECRET_KEY'));
    }

    public function test_it_fails_when_configured_but_no_token_was_submitted(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake();

        $this->assertTrue($this->fails(null));
        Http::assertNothingSent();
    }

    public function test_it_passes_when_cloudflare_confirms_the_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => true]),
        ]);

        $this->assertFalse($this->fails('valid-token'));
    }

    public function test_it_fails_when_cloudflare_rejects_the_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]),
        ]);

        $this->assertTrue($this->fails('invalid-token'));
    }

    public function test_it_fails_when_the_cloudflare_request_throws(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake(function () {
            throw new RuntimeException('network down');
        });

        $this->assertTrue($this->fails('some-token'));
    }
}
