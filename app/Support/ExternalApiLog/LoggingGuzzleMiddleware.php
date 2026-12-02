<?php

namespace App\Support\ExternalApiLog;

use GuzzleHttp\Promise\Create;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Guzzle middleware factory a Billingo API-hívásokhoz (lásd
 * App\Services\BillingoInvoiceProvider - a Swagger-generált kliens egy sima
 * GuzzleHttp\Client-et vár a konstruktorában) - a App\Support\
 * DynamoDbAdminLog\LoggingDynamoDbClientService AWS SDK HandlerList-es
 * mintájának Guzzle-megfelelője.
 */
final class LoggingGuzzleMiddleware
{
    /**
     * FONTOS: nincs $context paraméter - a BillingoInvoiceProvider (és ezzel
     * ez a middleware-lánc) singletonként van bekötve (lásd
     * BillingServiceProvider), egy queue worker processz pedig sok jobon át
     * él ugyanazzal a példánnyal. Ha itt egy konkrét ExternalApiRequestContext
     * példányt zárnánk a closure-be, az az ELSŐ feloldáskor "befagyna", és
     * minden KÉSŐBBI job rossz (már lezárt/mentett) kontextusba írna. Ehelyett
     * minden egyes híváskor, a closure TESTÉBEN oldjuk fel a konténerből
     * (`scoped()` binding, lásd ExternalApiRequestContext docblockja) - így
     * mindig az aktuális kérés/job kontextusát kapjuk.
     */
    public static function make(): callable
    {
        return static function (callable $handler) {
            return static function (RequestInterface $request, array $options) use ($handler) {
                $context = app(ExternalApiRequestContext::class);
                $start = microtime(true);
                $requestBody = (string) $request->getBody();
                $ipAddress = ExternalApiLogEntry::resolveHostIp($request->getUri()->getHost());
                // A stream-et a (string) cast a végére pozicionálja - a
                // tényleges hívás elé vissza kell tekerni, különben Guzzle
                // egy üres body-t küldene el.
                if ($request->getBody()->isSeekable()) {
                    $request->getBody()->rewind();
                }

                return $handler($request, $options)->then(
                    static function (ResponseInterface $response) use ($request, $context, $start, $requestBody, $ipAddress) {
                        $context->addEntry(new ExternalApiLogEntry(
                            service: 'billingo',
                            direction: 'outgoing',
                            method: $request->getMethod(),
                            url: (string) $request->getUri(),
                            requestHeaders: ExternalApiLogEntry::redactHeaders(self::flattenHeaders($request->getHeaders())),
                            requestBody: $requestBody ?: null,
                            responseStatus: $response->getStatusCode(),
                            responseHeaders: ExternalApiLogEntry::redactHeaders(self::flattenHeaders($response->getHeaders())),
                            responseBody: self::readResponseBody($response),
                            timeMs: (microtime(true) - $start) * 1000,
                            timestamp: $start,
                            ipAddress: $ipAddress,
                        ));

                        return $response;
                    },
                    static function ($reason) use ($request, $context, $start, $requestBody, $ipAddress) {
                        $context->addEntry(new ExternalApiLogEntry(
                            service: 'billingo',
                            direction: 'outgoing',
                            method: $request->getMethod(),
                            url: (string) $request->getUri(),
                            requestHeaders: ExternalApiLogEntry::redactHeaders(self::flattenHeaders($request->getHeaders())),
                            requestBody: $requestBody ?: null,
                            responseStatus: null,
                            responseHeaders: [],
                            responseBody: null,
                            timeMs: (microtime(true) - $start) * 1000,
                            timestamp: $start,
                            error: $reason instanceof Throwable ? $reason->getMessage() : (string) $reason,
                            ipAddress: $ipAddress,
                        ));

                        return Create::rejectionFor($reason);
                    }
                );
            };
        };
    }

    /**
     * @param  array<string, list<string>>  $headers
     * @return array<string, string>
     */
    private static function flattenHeaders(array $headers): array
    {
        $flat = [];
        foreach ($headers as $name => $values) {
            $flat[$name] = implode(', ', $values);
        }

        return $flat;
    }

    /**
     * A response body stream-jét NEM szabad "elfogyasztva" hagyni (a
     * Swagger-generált kliens ezután még maga is beolvassa/dekódolja) -
     * ezért olvasás után expliciten visszatekerjük.
     *
     * Bináris választ (pl. a számla PDF-je) nem mentünk: a log szöveges
     * (utf8mb4) oszlopába írva az INSERT elszállna, és amúgy sem olvasható -
     * helyette csak a méretét és típusát naplózzuk.
     */
    private static function readResponseBody(ResponseInterface $response): ?string
    {
        $body = $response->getBody();

        if (! $body->isSeekable()) {
            return null;
        }

        $body->rewind();
        $contents = $body->getContents();
        $body->rewind();

        if ($contents !== '' && ! mb_check_encoding($contents, 'UTF-8')) {
            return sprintf('[bináris tartalom, %d bájt, %s]', strlen($contents), $response->getHeaderLine('Content-Type') ?: 'ismeretlen típus');
        }

        return $contents ?: null;
    }
}
