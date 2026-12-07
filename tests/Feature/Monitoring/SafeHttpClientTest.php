<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class SafeHttpClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'example.com' => ['93.184.216.34'],
            'other.example.com' => ['93.184.216.35'],
            'internal.example.com' => ['10.0.0.5'],
            'mixed.example.com' => ['93.184.216.34', '169.254.169.254'],
            'rebind.example.com' => ['::1'],
        ]));
        Http::preventStrayRequests();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'loopback ip' => ['http://127.0.0.1/', UnsafeTargetException::PRIVATE_ADDRESS],
            'aws metadata' => ['http://169.254.169.254/latest/meta-data/', UnsafeTargetException::PRIVATE_ADDRESS],
            'ipv6 loopback' => ['http://[::1]/', UnsafeTargetException::PRIVATE_ADDRESS],
            'private ip' => ['https://10.0.0.5/', UnsafeTargetException::PRIVATE_ADDRESS],
            'localhost' => ['http://localhost/', UnsafeTargetException::PRIVATE_ADDRESS],
            'subdomain of localhost' => ['http://api.localhost/', UnsafeTargetException::PRIVATE_ADDRESS],
            'decimal ip' => ['http://2130706433/', UnsafeTargetException::PRIVATE_ADDRESS],
            'hex ip' => ['http://0x7f.1/', UnsafeTargetException::PRIVATE_ADDRESS],
            'host resolving to a private ip' => ['https://internal.example.com/', UnsafeTargetException::PRIVATE_ADDRESS],
            'host with one private record' => ['https://mixed.example.com/', UnsafeTargetException::PRIVATE_ADDRESS],
            'host resolving to ipv6 loopback' => ['https://rebind.example.com/', UnsafeTargetException::PRIVATE_ADDRESS],
            'unresolvable host' => ['https://nope.invalid/', UnsafeTargetException::UNRESOLVABLE],
            'ftp scheme' => ['ftp://example.com/', UnsafeTargetException::SCHEME_NOT_ALLOWED],
            'file scheme' => ['file:///etc/passwd', UnsafeTargetException::INVALID_URL],
            'ssh port' => ['http://example.com:22/', UnsafeTargetException::PORT_NOT_ALLOWED],
            'credentials in url' => ['http://user:pass@example.com/', UnsafeTargetException::INVALID_URL],
            'credentials that hide the real host' => ['http://example.com@127.0.0.1/', UnsafeTargetException::INVALID_URL],
            'not a url' => ['not a url', UnsafeTargetException::INVALID_URL],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_it_refuses_unsafe_targets_without_sending_anything(string $url, string $reason): void
    {
        try {
            app(SafeHttpClient::class)->send('GET', $url);
            $this->fail('Unsafe target was not refused.');
        } catch (UnsafeTargetException $exception) {
            $this->assertSame($reason, $exception->reason);
        }

        Http::assertNothingSent();
    }

    public function test_it_sends_a_request_with_the_bot_user_agent(): void
    {
        Http::fake(['example.com/*' => Http::response('ok', 200)]);

        $result = app(SafeHttpClient::class)->send('GET', 'https://example.com/health');

        $this->assertSame(200, $result->response->status());
        $this->assertSame('https://example.com/health', $result->finalUrl);
        $this->assertSame(0, $result->redirectCount);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->header('User-Agent')[0], 'MonitoringBot/1.0'));
    }

    public function test_it_follows_redirects_and_resolves_relative_locations(): void
    {
        Http::fake([
            'example.com/old' => Http::response('', 301, ['Location' => '/new']),
            'example.com/new' => Http::response('', 302, ['Location' => 'https://other.example.com/final']),
            'other.example.com/final' => Http::response('done', 200),
        ]);

        $result = app(SafeHttpClient::class)->send('GET', 'https://example.com/old');

        $this->assertSame('https://other.example.com/final', $result->finalUrl);
        $this->assertSame(2, $result->redirectCount);
        $this->assertSame('done', $result->response->body());
    }

    public function test_it_refuses_a_redirect_to_an_internal_address_after_the_first_request(): void
    {
        Http::fake(['example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/'])]);

        try {
            app(SafeHttpClient::class)->send('GET', 'https://example.com/start');
            $this->fail('Redirect to an internal address was followed.');
        } catch (UnsafeTargetException $exception) {
            $this->assertSame(UnsafeTargetException::PRIVATE_ADDRESS, $exception->reason);
        }

        Http::assertSentCount(1);
    }

    public function test_it_refuses_a_redirect_to_a_host_that_resolves_to_a_private_address(): void
    {
        Http::fake(['example.com/*' => Http::response('', 302, ['Location' => 'https://internal.example.com/admin'])]);

        $this->expectException(UnsafeTargetException::class);

        try {
            app(SafeHttpClient::class)->send('GET', 'https://example.com/start');
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_it_stops_after_too_many_redirects(): void
    {
        config()->set('monitoring.max_redirects', 3);
        Http::fake(['example.com/*' => Http::response('', 302, ['Location' => 'https://example.com/loop'])]);

        try {
            app(SafeHttpClient::class)->send('GET', 'https://example.com/loop');
            $this->fail('Redirect loop was not stopped.');
        } catch (UnsafeTargetException $exception) {
            $this->assertSame(UnsafeTargetException::TOO_MANY_REDIRECTS, $exception->reason);
        }

        Http::assertSentCount(4);
    }

    public function test_a_see_other_redirect_switches_the_method_to_get(): void
    {
        Http::fake([
            'example.com/form' => Http::response('', 303, ['Location' => '/result']),
            'example.com/result' => Http::response('ok', 200),
        ]);

        app(SafeHttpClient::class)->send('POST', 'https://example.com/form');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_ends_with($request->url(), '/result'));
    }
}
