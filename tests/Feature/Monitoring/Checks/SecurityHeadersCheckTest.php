<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Checks\SecurityHeadersCheck;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class SecurityHeadersCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function runCheck(array $headers, string $url = 'https://example.com/'): CheckOutcome
    {
        Http::fake(['example.com/*' => Http::response('ok', 200, $headers)]);

        return app(SecurityHeadersCheck::class)->run(Monitor::factory()->unowned()->make(['url' => $url]));
    }

    public function test_a_response_with_every_header_passes(): void
    {
        $outcome = $this->runCheck([
            'Strict-Transport-Security' => 'max-age=31536000',
            'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);

        $this->assertTrue($outcome->passed);
        $this->assertSame([], $outcome->details['missing']);
    }

    public function test_missing_headers_are_listed_by_stable_code(): void
    {
        $outcome = $this->runCheck([]);

        $this->assertFalse($outcome->passed);
        $this->assertSame('security_headers_missing', $outcome->error);
        $this->assertSame(
            ['strict_transport_security', 'content_security_policy', 'x_content_type_options', 'clickjacking_protection', 'referrer_policy'],
            $outcome->details['missing'],
        );
    }

    public function test_x_frame_options_satisfies_the_clickjacking_protection(): void
    {
        $outcome = $this->runCheck(['X-Frame-Options' => 'DENY']);

        $this->assertNotContains('clickjacking_protection', $outcome->details['missing']);
    }

    public function test_hsts_is_not_required_over_plain_http(): void
    {
        $outcome = $this->runCheck([], 'http://example.com/');

        $this->assertNotContains('strict_transport_security', $outcome->details['missing']);
    }
}
