<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Rules\PublicUrl;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class PublicUrlRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
        ]));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function urls(): array
    {
        return [
            'public https url' => ['https://example.com/health', true],
            'public url with an allowed port' => ['http://example.com:8080/', true],
            'host that does not resolve yet' => ['https://not-live-yet.example.org/', true],
            'loopback' => ['http://127.0.0.1/', false],
            'metadata address' => ['http://169.254.169.254/', false],
            'host resolving to a private address' => ['https://internal.example.com/', false],
            'ftp' => ['ftp://example.com/', false],
            'disallowed port' => ['http://example.com:22/', false],
            'not a url' => ['example', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_it_validates_urls(string $url, bool $valid): void
    {
        $validator = Validator::make(['url' => $url], ['url' => [new PublicUrl]]);

        $this->assertSame($valid, $validator->passes());
    }

    public function test_it_rejects_non_string_values_with_a_translated_message(): void
    {
        app()->setLocale('en');

        $validator = Validator::make(['url' => ['x']], ['url' => [new PublicUrl]]);

        $this->assertTrue($validator->fails());
        $this->assertSame('Enter a valid http:// or https:// address.', $validator->errors()->first('url'));
    }
}
