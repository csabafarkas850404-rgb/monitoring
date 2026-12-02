<?php

namespace App\Support\ExternalApiLog;

use Stripe\HttpClient\ClientInterface;
use Throwable;

/**
 * Dekorátor a Stripe SDK alap Curl-kliense körül (lásd
 * App\Providers\ExternalApiLogServiceProvider::boot() - \Stripe\ApiRequestor
 * ::setHttpClient()-tel kötjük be), a App\Support\DynamoDbAdminLog\
 * LoggingDynamoDbClientService mintájára, de a Stripe SDK-nak NINCS
 * Guzzle/handler-lánc jellegű middleware-rendszere (saját, egyszerű
 * ClientInterface::request()-je van) - ezért itt nem egy Guzzle middleware-t
 * akasztunk be, hanem magát a ClientInterface-t dekoráljuk.
 *
 * Minden Cashier::stripe()-on és Laravel\Cashier Billable trait-en keresztüli
 * hívás (checkout, refund, price lekérdezés, stb.) ezen megy át, a Stripe
 * SDK/Cashier kódjához hozzá kellene nyúlni nélkül.
 */
final class LoggingStripeHttpClient implements ClientInterface
{
    public function __construct(
        private readonly ClientInterface $inner,
    ) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        // FONTOS: ez a kliens \Stripe\ApiRequestor::setHttpClient()-tel EGYSZER
        // kerül bekötve (statikus, a teljes PHP-processz élettartamára - lásd
        // ExternalApiLogServiceProvider::boot()), egy queue worker processz
        // pedig sok jobon át él. A kontextust ezért SOSEM a konstruktorban,
        // hanem itt, hívásonként oldjuk fel a konténerből - az
        // ExternalApiRequestContext `scoped()` binding (lásd ott a
        // docblockot), így ez mindig az AKTUÁLIS kérés/job kontextusát adja
        // vissza, nem egy a legelső feloldáskor "befagyott" példányt.
        $context = app(ExternalApiRequestContext::class);
        $start = microtime(true);
        $requestHeaders = ExternalApiLogEntry::redactHeaders(self::parseHeaderLines($headers));
        $requestBody = $this->encodeParams($params);
        $ipAddress = ExternalApiLogEntry::resolveHostIp((string) parse_url($absUrl, PHP_URL_HOST));

        try {
            [$rbody, $rcode, $rheaders] = $this->inner->request($method, $absUrl, $headers, $params, $hasFile, $apiMode, $maxNetworkRetries);
        } catch (Throwable $e) {
            $context->addEntry(new ExternalApiLogEntry(
                service: 'stripe',
                direction: 'outgoing',
                method: strtoupper($method),
                url: $absUrl,
                requestHeaders: $requestHeaders,
                requestBody: $requestBody,
                responseStatus: null,
                responseHeaders: [],
                responseBody: null,
                timeMs: (microtime(true) - $start) * 1000,
                timestamp: $start,
                error: $e->getMessage(),
                ipAddress: $ipAddress,
            ));

            throw $e;
        }

        $context->addEntry(new ExternalApiLogEntry(
            service: 'stripe',
            direction: 'outgoing',
            method: strtoupper($method),
            url: $absUrl,
            requestHeaders: $requestHeaders,
            requestBody: $requestBody,
            responseStatus: $rcode,
            responseHeaders: ExternalApiLogEntry::redactHeaders(is_array($rheaders) ? $rheaders : []),
            responseBody: is_string($rbody) ? $rbody : null,
            timeMs: (microtime(true) - $start) * 1000,
            timestamp: $start,
            ipAddress: $ipAddress,
        ));

        return [$rbody, $rcode, $rheaders];
    }

    /**
     * A Stripe SDK a headereket "Kulcs: érték" nyers stringek LISTÁJÁKÉNT
     * adja át (nem asszociatív tömbként) - lásd ClientInterface::request()
     * docblockja.
     *
     * @param  list<string>  $lines
     * @return array<string, string>
     */
    private static function parseHeaderLines(array $lines): array
    {
        $headers = [];

        foreach ($lines as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $headers[trim($name)] = trim($value);
        }

        return $headers;
    }

    private function encodeParams(array $params): ?string
    {
        if (empty($params)) {
            return null;
        }

        return json_encode($params, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: null;
    }

    public function getUserAgentInfo(): ?array
    {
        if (method_exists($this->inner, 'getUserAgentInfo')) {
            return $this->inner->getUserAgentInfo();
        }

        return null;
    }
}
