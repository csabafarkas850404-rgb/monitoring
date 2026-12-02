<?php

namespace Tests\Unit\Services;

use App\Services\TurnstileVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileVerifierTest extends TestCase
{
    /**
     * A hálózati-hiba ág Log::warning()-ot ír, amit az error-reporter DB-be ment.
     */
    use RefreshDatabase;

    public function test_it_is_configured_only_with_a_secret_key(): void
    {
        config(['services.turnstile.secret_key' => null]);
        $this->assertFalse(app(TurnstileVerifier::class)->isConfigured());

        config(['services.turnstile.secret_key' => 'secret']);
        $this->assertTrue(app(TurnstileVerifier::class)->isConfigured());
    }

    public function test_it_posts_the_token_to_siteverify_and_reports_the_result(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => true])->push(['success' => false])->push('', 500)]);

        $verifier = app(TurnstileVerifier::class);

        $this->assertTrue($verifier->verify('token', '203.0.113.5'));
        $this->assertFalse($verifier->verify('token', '203.0.113.5'));
        $this->assertFalse($verifier->verify('token', null));
        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['remoteip'] === '203.0.113.5' && $request['secret'] === 'secret');
    }

    public function test_a_network_error_is_a_failed_verification(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->assertFalse(app(TurnstileVerifier::class)->verify('token', null));
    }
}
