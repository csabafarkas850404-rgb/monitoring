<?php

namespace App\Http\Middleware;

use App\Support\ExternalApiLog\ExternalApiLogEntry;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\ExternalApiRequestLogContext;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A App\Http\Middleware\TrackDynamoDbRequestLifecycle mintájára - a
 * HTTP kérés közben történő kimenő Stripe/Billingo hívásokat perzisztálja
 * (lásd App\Support\ExternalApiLog\ExternalApiRequestContext). A queue
 * jobokban történő hívásokat (a Billingo-forgalom túlnyomó része ilyen) a
 * App\Providers\ExternalApiLogServiceProvider Queue::after()/failing()
 * bekötése kezeli KÜLÖN, mert azokhoz nincs HTTP kérés-életciklus.
 *
 * A BEJÖVŐ Stripe webhookot (routes/web.php 'cashier.webhook' - lásd
 * App\Http\Controllers\StripeWebhookController, ami a Laravel\Cashier\Http\
 * Controllers\WebhookController::handleWebhook()-ot örökli, módosítás
 * nélkül) SZÁNDÉKOSAN itt, a middleware-ben naplózzuk, NEM a controllerben -
 * itt már megvan a TÉNYLEGES válasz (Response objektum, valódi HTTP
 * státuszkóddal), amit egy Cashier-eseményre (WebhookReceived/WebhookHandled)
 * feliratkozva nem tudnánk megbízhatóan megállapítani (a WebhookHandled pl.
 * el sem sülne egy dobott kivétel esetén).
 */
final class TrackExternalApiRequestLifecycle
{
    public function __construct(
        private readonly ExternalApiRequestContext $context,
        private readonly SqlCacheRequestContext $sqlCacheContext,
        private readonly ExternalApiLogStorage $storage,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('external-api-log.enabled', true)) {
            return;
        }

        if ($request->is('admin*')) {
            return;
        }

        $entries = $this->context->getEntries();

        if ($request->routeIs('cashier.webhook')) {
            $entries[] = $this->buildIncomingWebhookEntry($request, $response);
        }

        if (empty($entries)) {
            return;
        }

        $route = $request->route();
        $actionName = $route ? $route->getActionName() : null;
        $startTime = $this->sqlCacheContext->getStartTime();
        $durationMs = (microtime(true) - $startTime) * 1000;

        $logContext = new ExternalApiRequestLogContext(
            $this->sqlCacheContext->getTraceId(),
            $request->method(),
            $request->fullUrl(),
            $actionName,
            $startTime,
            $durationMs,
            $entries,
        );

        $this->storage->saveOrReport($logContext);
    }

    private function buildIncomingWebhookEntry(Request $request, Response $response): ExternalApiLogEntry
    {
        $responseBody = method_exists($response, 'getContent') ? $response->getContent() : null;

        return new ExternalApiLogEntry(
            service: 'stripe',
            direction: 'incoming',
            method: $request->method(),
            url: $request->fullUrl(),
            requestHeaders: ExternalApiLogEntry::redactHeaders($request->headers->all()),
            requestBody: $request->getContent() ?: null,
            responseStatus: $response->getStatusCode(),
            responseHeaders: ExternalApiLogEntry::redactHeaders($response->headers->all()),
            responseBody: $responseBody ?: null,
            timeMs: 0.0,
            timestamp: microtime(true),
            ipAddress: $request->ip(),
        );
    }
}
