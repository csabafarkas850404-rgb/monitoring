<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackExternalApiRequestLifecycle;
use App\Support\ExternalApiLog\ExternalApiLogEntry;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\ExternalApiRequestLogContext;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * A kérés végén perzisztálja a közben történt külső API-hívásokat (Stripe,
 * Billingo) az admin naplóba. A middleware-t a bootstrap/app.php teszt-
 * környezetben nem regisztrálja, ezért itt közvetlenül hívjuk.
 */
class TrackExternalApiRequestLifecycleTest extends TestCase
{
    protected function tearDown(): void
    {
        (new ExternalApiLogStorage)->clear();

        parent::tearDown();
    }

    /**
     * @return list<ExternalApiRequestLogContext>
     */
    private function savedLogs(): array
    {
        $storage = new ExternalApiLogStorage;

        return array_map(
            fn ($summary) => $storage->findByTraceId($summary->traceId),
            $storage->paginate(50)['items'],
        );
    }

    private function outgoingCall(): ExternalApiLogEntry
    {
        return new ExternalApiLogEntry(
            service: 'billingo',
            direction: 'outgoing',
            method: 'POST',
            url: 'https://api.billingo.hu/v3/documents',
            requestHeaders: ['X-API-KEY' => 'REDACTED'],
            requestBody: '{"partner_id":555}',
            responseStatus: 200,
            responseHeaders: [],
            responseBody: '{"id":9001}',
            timeMs: 120.0,
            timestamp: microtime(true),
        );
    }

    private function terminate(Request $request, Response $response = new Response('OK')): void
    {
        $this->app->make(TrackExternalApiRequestLifecycle::class)->terminate($request, $response);
    }

    public function test_the_external_calls_of_a_request_are_saved_when_it_ends(): void
    {
        app(ExternalApiRequestContext::class)->addEntry($this->outgoingCall());

        $this->terminate(Request::create('/payment/subscription', 'POST'));

        [$log] = $this->savedLogs();
        $this->assertSame(app(SqlCacheRequestContext::class)->getTraceId(), $log->traceId);
        $this->assertSame('POST', $log->method);
        $this->assertStringEndsWith('/payment/subscription', $log->uri);
        $this->assertCount(1, $log->entries);
        $this->assertSame('billingo', $log->entries[0]->service);
        $this->assertSame('{"id":9001}', $log->entries[0]->responseBody);
    }

    public function test_a_request_without_external_calls_saves_nothing(): void
    {
        $this->terminate(Request::create('/home'));

        $this->assertSame([], $this->savedLogs());
    }

    /**
     * Az admin napló oldalai maguk is kérések - a saját forgalmuk ne
     * töltse tele a naplót.
     */
    public function test_admin_requests_are_not_logged(): void
    {
        app(ExternalApiRequestContext::class)->addEntry($this->outgoingCall());

        $this->terminate(Request::create('/admin/refunds/1', 'POST'));

        $this->assertSame([], $this->savedLogs());
    }

    public function test_an_incoming_stripe_webhook_is_logged_with_its_payload_and_our_response(): void
    {
        $request = Request::create('/stripe/webhook', 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc'], content: '{"type":"invoice.paid"}');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('cashier.webhook'));

        $this->terminate($request, new Response('Webhook Handled', 200));

        [$log] = $this->savedLogs();
        $entry = $log->entries[0];
        $this->assertSame('stripe', $entry->service);
        $this->assertSame('incoming', $entry->direction);
        $this->assertSame('{"type":"invoice.paid"}', $entry->requestBody);
        $this->assertSame('REDACTED', $entry->requestHeaders['stripe-signature']);
        $this->assertSame(200, $entry->responseStatus);
        $this->assertSame('Webhook Handled', $entry->responseBody);
    }

    public function test_nothing_is_saved_when_the_log_is_switched_off(): void
    {
        config(['external-api-log.enabled' => false]);
        app(ExternalApiRequestContext::class)->addEntry($this->outgoingCall());

        $this->terminate(Request::create('/payment/subscription', 'POST'));

        $this->assertSame([], $this->savedLogs());
    }
}
