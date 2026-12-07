<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\DomainExpiryCheck;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Models\Monitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class DomainExpiryCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'data.iana.org' => ['93.184.216.40'],
            'rdap.verisign.com' => ['93.184.216.41'],
            'rdap.nominet.uk' => ['93.184.216.42'],
        ]));
        Http::preventStrayRequests();
    }

    /**
     * @return array<string, mixed>
     */
    private function bootstrap(): array
    {
        return ['services' => [
            [['com', 'net'], ['https://rdap.verisign.com/com/v1/']],
            [['uk'], ['https://rdap.nominet.uk/uk/']],
        ]];
    }

    private function rdap(CarbonImmutable $expires): array
    {
        return ['events' => [
            ['eventAction' => 'registration', 'eventDate' => '2010-01-01T00:00:00Z'],
            ['eventAction' => 'expiration', 'eventDate' => $expires->toIso8601String()],
        ]];
    }

    public function test_it_reads_the_expiry_date_from_rdap(): void
    {
        Http::fake([
            'data.iana.org/*' => Http::response($this->bootstrap()),
            'rdap.verisign.com/com/v1/domain/example.com' => Http::response($this->rdap(CarbonImmutable::now()->addDays(100)->addHour())),
        ]);

        $outcome = app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://www.example.com/']));

        $this->assertTrue($outcome->passed);
        $this->assertTrue($outcome->details['available']);
        $this->assertSame(100, $outcome->details['days_left']);
    }

    public function test_an_expired_domain_fails(): void
    {
        Http::fake([
            'data.iana.org/*' => Http::response($this->bootstrap()),
            'rdap.verisign.com/*' => Http::response($this->rdap(CarbonImmutable::now()->subDays(2))),
        ]);

        $outcome = app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.com/']));

        $this->assertFalse($outcome->passed);
        $this->assertSame('domain_expired', $outcome->error);
    }

    public function test_a_tld_without_rdap_is_reported_as_unavailable_not_as_an_error(): void
    {
        Http::fake(['data.iana.org/*' => Http::response($this->bootstrap())]);

        $outcome = app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.hu/']));

        $this->assertTrue($outcome->passed);
        $this->assertFalse($outcome->details['available']);
        $this->assertSame('rdap_not_supported', $outcome->details['reason']);
    }

    public function test_it_falls_back_to_three_labels_for_second_level_suffixes(): void
    {
        Http::fake([
            'data.iana.org/*' => Http::response($this->bootstrap()),
            'rdap.nominet.uk/uk/domain/co.uk' => Http::response('', 404),
            'rdap.nominet.uk/uk/domain/example.co.uk' => Http::response($this->rdap(CarbonImmutable::now()->addDays(30)->addHour())),
        ]);

        $outcome = app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.co.uk/']));

        $this->assertTrue($outcome->passed);
        $this->assertSame(30, $outcome->details['days_left']);
    }

    public function test_an_rdap_outage_is_not_the_customers_failure(): void
    {
        Http::fake([
            'data.iana.org/*' => Http::response($this->bootstrap()),
            'rdap.verisign.com/*' => Http::response('', 500),
        ]);

        $outcome = app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.com/']));

        $this->assertTrue($outcome->passed);
        $this->assertSame('rdap_unavailable', $outcome->details['reason']);
    }

    public function test_the_bootstrap_file_is_cached(): void
    {
        Http::fake([
            'data.iana.org/*' => Http::response($this->bootstrap()),
            'rdap.verisign.com/*' => Http::response($this->rdap(CarbonImmutable::now()->addDays(10))),
        ]);

        app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.com/']));
        app(DomainExpiryCheck::class)->run(Monitor::factory()->unowned()->make(['url' => 'https://example.net/']));

        Http::assertSentCount(3);
    }

    public function test_it_does_not_apply_to_ip_targets(): void
    {
        $this->assertFalse(app(DomainExpiryCheck::class)->appliesTo(Monitor::factory()->unowned()->make(['url' => 'https://93.184.216.34/'])));
        $this->assertTrue(app(DomainExpiryCheck::class)->appliesTo(Monitor::factory()->unowned()->make(['url' => 'https://example.com/'])));
    }
}
