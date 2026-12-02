<?php

namespace Tests\Feature;

use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\LoggingGuzzleMiddleware;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class LoggingGuzzleMiddlewareTest extends TestCase
{
    public function test_a_binary_response_body_is_logged_as_a_placeholder_and_still_reaches_the_caller(): void
    {
        $pdf = "%PDF-1.4\n\xE2\xE3\xCF\xD3\n%%EOF";
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/pdf'], $pdf),
        ]));
        $stack->push(LoggingGuzzleMiddleware::make());

        $response = (new Client(['handler' => $stack]))->get('https://api.billingo.test/documents/1/download');

        $this->assertSame($pdf, (string) $response->getBody());
        $entry = app(ExternalApiRequestContext::class)->getEntries()[0];
        $this->assertSame('[bináris tartalom, '.strlen($pdf).' bájt, application/pdf]', $entry->responseBody);
    }

    public function test_a_text_response_body_is_logged_as_is(): void
    {
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"id":1}'),
        ]));
        $stack->push(LoggingGuzzleMiddleware::make());

        (new Client(['handler' => $stack]))->get('https://api.billingo.test/documents/1');

        $this->assertSame('{"id":1}', app(ExternalApiRequestContext::class)->getEntries()[0]->responseBody);
    }
}
