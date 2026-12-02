<?php

namespace Tests\Feature;

use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\LoggingStripeHttpClient;
use RuntimeException;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;
use Throwable;

/**
 * A Stripe SDK hívásait naplózó HTTP-kliens (csak local/staging, lásd
 * ExternalApiLogServiceProviderTest). A titkos kulcsot hordozó Authorization
 * header nem kerülhet a naplóba, és a naplózás nem változtathat a Stripe
 * válaszán vagy hibáján.
 */
class LoggingStripeHttpClientTest extends TestCase
{
    /**
     * A 127.0.0.1 hoszt miatt nincs valódi DNS-feloldás
     * (ExternalApiLogEntry::resolveHostIp()).
     */
    private const string URL = 'https://127.0.0.1/v1/customers';

    /**
     * @param  array{0: string, 1: int, 2: array<string, string>}|Throwable  $result
     */
    private function innerClient(array|Throwable $result): ClientInterface
    {
        return new class($result) implements ClientInterface
        {
            public function __construct(private readonly array|Throwable $result) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                if ($this->result instanceof Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        };
    }

    public function test_a_call_is_logged_with_the_secret_key_redacted_and_the_response_returned_unchanged(): void
    {
        $stripeResponse = ['{"id":"cus_123"}', 200, ['Request-Id' => 'req_1']];
        $client = new LoggingStripeHttpClient($this->innerClient($stripeResponse));

        $result = $client->request('post', self::URL, ['Authorization: Bearer sk_test_secret', 'Stripe-Version: 2026-01-01'], ['email' => 'vevo@example.com'], false);

        $this->assertSame($stripeResponse, $result);
        $entry = app(ExternalApiRequestContext::class)->getEntries()[0];
        $this->assertSame('stripe', $entry->service);
        $this->assertSame('POST', $entry->method);
        $this->assertSame(self::URL, $entry->url);
        $this->assertSame(['Authorization' => 'REDACTED', 'Stripe-Version' => '2026-01-01'], $entry->requestHeaders);
        $this->assertSame(['email' => 'vevo@example.com'], json_decode($entry->requestBody, true));
        $this->assertSame(200, $entry->responseStatus);
        $this->assertSame('{"id":"cus_123"}', $entry->responseBody);
        $this->assertNull($entry->error);
    }

    public function test_a_failed_call_is_logged_with_the_error_and_the_exception_is_rethrown(): void
    {
        $client = new LoggingStripeHttpClient($this->innerClient(new RuntimeException('Connection timed out')));

        try {
            $client->request('get', self::URL, ['Authorization: Bearer sk_test_secret'], [], false);
            $this->fail('A kivételnek tovább kellett volna jutnia a hívóhoz.');
        } catch (RuntimeException $e) {
            $this->assertSame('Connection timed out', $e->getMessage());
        }

        $entry = app(ExternalApiRequestContext::class)->getEntries()[0];
        $this->assertSame('Connection timed out', $entry->error);
        $this->assertNull($entry->responseStatus);
        $this->assertSame(['Authorization' => 'REDACTED'], $entry->requestHeaders);
    }
}
