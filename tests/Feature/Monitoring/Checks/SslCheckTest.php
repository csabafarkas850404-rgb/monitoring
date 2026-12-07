<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Checks\SslCheck;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\TlsHandshakeResult;
use Carbon\CarbonImmutable;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\Support\Monitoring\FakeTlsCertificateFetcher;
use Tests\TestCase;

class SslCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34'], 'www.example.com' => ['93.184.216.34']]));
    }

    private function runCheck(TlsHandshakeResult $result, string $url = 'https://example.com/'): CheckOutcome
    {
        $this->app->instance(TlsCertificateFetcher::class, new FakeTlsCertificateFetcher($result));

        return app(SslCheck::class)->run(Monitor::factory()->unowned()->make(['url' => $url]));
    }

    public function test_a_valid_certificate_passes_and_reports_the_days_left(): void
    {
        $outcome = $this->runCheck(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(40)->addHour()->timestamp, ['example.com']));

        $this->assertTrue($outcome->passed);
        $this->assertSame(40, $outcome->details['days_left']);
        $this->assertSame("Let's Encrypt", $outcome->details['issuer']);
    }

    public function test_an_expired_certificate_fails(): void
    {
        $outcome = $this->runCheck(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->subDay()->timestamp, ['example.com']));

        $this->assertFalse($outcome->passed);
        $this->assertSame('ssl_expired', $outcome->error);
        $this->assertLessThan(0, $outcome->details['days_left']);
    }

    public function test_a_certificate_for_another_host_fails(): void
    {
        $outcome = $this->runCheck(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(60)->timestamp, ['other.test']));

        $this->assertFalse($outcome->passed);
        $this->assertSame('ssl_hostname_mismatch', $outcome->error);
    }

    public function test_a_wildcard_covers_exactly_one_label(): void
    {
        $valid = CarbonImmutable::now()->addDays(60)->timestamp;

        $this->assertTrue($this->runCheck(FakeTlsCertificateFetcher::certificate($valid, ['*.example.com']), 'https://www.example.com/')->passed);
        $this->assertSame('ssl_hostname_mismatch', $this->runCheck(FakeTlsCertificateFetcher::certificate($valid, ['*.example.com']), 'https://example.com/')->error);
    }

    public function test_the_common_name_is_used_when_there_are_no_alternative_names(): void
    {
        $outcome = $this->runCheck(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(60)->timestamp, [], 'example.com'));

        $this->assertTrue($outcome->passed);
    }

    public function test_an_untrusted_chain_fails_even_if_the_name_matches(): void
    {
        $certificate = FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(60)->timestamp, ['example.com'])->certificate;

        $outcome = $this->runCheck(new TlsHandshakeResult(true, false, $certificate, 'certificate verify failed'));

        $this->assertFalse($outcome->passed);
        $this->assertSame('ssl_untrusted', $outcome->error);
    }

    public function test_a_failed_handshake_is_reported(): void
    {
        $outcome = $this->runCheck(new TlsHandshakeResult(false, false, null, 'Connection refused'));

        $this->assertFalse($outcome->passed);
        $this->assertSame('ssl_connection_failed', $outcome->error);
    }

    public function test_it_only_applies_to_https_monitors(): void
    {
        $this->assertTrue(app(SslCheck::class)->appliesTo(Monitor::factory()->unowned()->make(['url' => 'https://example.com'])));
        $this->assertFalse(app(SslCheck::class)->appliesTo(Monitor::factory()->unowned()->make(['url' => 'http://example.com'])));
        $this->assertFalse(app(SslCheck::class)->appliesTo(Monitor::factory()->unowned()->tcpPort()->make()));
    }
}
