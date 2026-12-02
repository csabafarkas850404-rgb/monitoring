<?php

namespace Tests\Feature;

use App\Models\DynamoExternalApiLog;
use App\Support\ExternalApiLog\ExternalApiLogEntry;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestLogContext;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

class ExternalApiLogStorageTest extends TestCase
{
    private ExternalApiLogStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = new ExternalApiLogStorage;
    }

    protected function tearDown(): void
    {
        $this->storage->clear();

        parent::tearDown();
    }

    private function entry(string $service = 'stripe', ?string $error = null, ?string $responseBody = '{"id":"re_123"}', string $url = 'https://api.stripe.com/v1/refunds'): ExternalApiLogEntry
    {
        return new ExternalApiLogEntry(
            service: $service,
            direction: 'outgoing',
            method: 'POST',
            url: $url,
            requestHeaders: ['authorization' => 'REDACTED'],
            requestBody: '{"amount":1000}',
            responseStatus: $error === null ? 200 : null,
            responseHeaders: ['content-type' => 'application/json'],
            responseBody: $responseBody,
            timeMs: 120.4,
            timestamp: 1700000000.2,
            error: $error,
            ipAddress: '1.2.3.4',
        );
    }

    /**
     * @param  list<ExternalApiLogEntry>|null  $entries
     */
    private function context(string $traceId = 'trace-1', ?float $startTime = null, ?array $entries = null, string $uri = '/admin/refunds'): ExternalApiRequestLogContext
    {
        return new ExternalApiRequestLogContext(
            traceId: $traceId,
            method: 'POST',
            uri: $uri,
            actionName: 'App\\Http\\Controllers\\Admin\\AdminRefundController@store',
            startTime: $startTime ?? microtime(true),
            durationMs: 250.5,
            entries: $entries ?? [$this->entry(), $this->entry('billingo', 'Connection timed out', null)],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rawItem(string $traceId, string $sortKey): array
    {
        $prototype = new DynamoExternalApiLog;
        $result = $prototype->getClient()->getItem([
            'TableName' => $prototype->getTable(),
            'Key' => DynamoDb::marshalItem(['trace_id' => $traceId, 'sort_key' => $sortKey]),
        ]);

        return DynamoDb::unmarshalItem($result['Item']);
    }

    public function test_a_saved_log_is_read_back_with_the_details_of_every_call(): void
    {
        $this->storage->save($this->context('trace-abc'));

        $context = $this->storage->findByTraceId('trace-abc');

        $this->assertNotNull($context);
        $this->assertSame('/admin/refunds', $context->uri);
        $this->assertSame('App\\Http\\Controllers\\Admin\\AdminRefundController@store', $context->actionName);
        $this->assertSame(250.5, $context->durationMs);
        $this->assertCount(2, $context->entries);

        [$stripe, $billingo] = $context->entries;
        $this->assertSame('stripe', $stripe->service);
        $this->assertSame('outgoing', $stripe->direction);
        $this->assertSame('https://api.stripe.com/v1/refunds', $stripe->url);
        $this->assertSame(['authorization' => 'REDACTED'], $stripe->requestHeaders);
        $this->assertSame('{"amount":1000}', $stripe->requestBody);
        $this->assertSame(200, $stripe->responseStatus);
        $this->assertSame(['content-type' => 'application/json'], $stripe->responseHeaders);
        $this->assertSame('{"id":"re_123"}', $stripe->responseBody);
        $this->assertSame(120.4, $stripe->timeMs);
        $this->assertSame('1.2.3.4', $stripe->ipAddress);
        $this->assertNull($stripe->error);
        $this->assertSame('billingo', $billingo->service);
        $this->assertSame('Connection timed out', $billingo->error);
        $this->assertNull($billingo->responseStatus);
        $this->assertNull($billingo->responseBody);
    }

    public function test_an_unknown_trace_id_returns_null(): void
    {
        $this->assertNull($this->storage->findByTraceId('does-not-exist'));
    }

    public function test_calls_come_back_in_the_order_they_happened(): void
    {
        $entries = array_map(fn (int $i) => $this->entry(url: "https://api.stripe.com/v1/call-{$i}"), range(1, 12));
        $this->storage->save($this->context(entries: $entries));

        $urls = array_map(fn (ExternalApiLogEntry $entry) => $entry->url, $this->storage->findByTraceId('trace-1')->entries);

        $this->assertSame(array_map(fn (int $i) => "https://api.stripe.com/v1/call-{$i}", range(1, 12)), $urls);
    }

    public function test_every_item_expires_after_the_configured_retention(): void
    {
        $this->freezeTime();
        config(['external-api-log.retention_days' => 3]);

        $this->storage->save($this->context());

        $expectedTtl = now()->addDays(3)->getTimestamp();
        $this->assertSame($expectedTtl, (int) $this->rawItem('trace-1', DynamoExternalApiLog::META_SORT_KEY)['ttl']);
        $this->assertSame($expectedTtl, (int) $this->rawItem('trace-1', '000001')['ttl']);
        $this->assertSame($expectedTtl, (int) $this->rawItem('trace-1', '000002')['ttl']);
    }

    public function test_oversized_and_non_utf8_bodies_are_stored_safely(): void
    {
        $oversized = str_repeat('á', ExternalApiLogStorage::MAX_BODY_BYTES);
        $entries = [$this->entry(responseBody: $oversized), $this->entry(responseBody: "valid \xFF broken")];
        $this->storage->save($this->context(entries: $entries));

        [$long, $broken] = $this->storage->findByTraceId('trace-1')->entries;

        $this->assertTrue(mb_check_encoding($long->responseBody, 'UTF-8'));
        $this->assertLessThan(ExternalApiLogStorage::MAX_BODY_BYTES + 200, strlen($long->responseBody));
        $this->assertStringContainsString('csonkolva', $long->responseBody);
        $this->assertSame('valid ? broken', $broken->responseBody);
    }

    public function test_calls_over_the_limit_are_counted_but_not_stored(): void
    {
        $limit = ExternalApiLogStorage::MAX_ENTRIES;
        $this->storage->save($this->context(entries: array_map(fn () => $this->entry(), range(1, $limit + 5))));

        $context = $this->storage->findByTraceId('trace-1');

        $this->assertCount($limit, $context->entries);
        $this->assertSame(5, $context->entriesOmitted);
        $this->assertSame($limit + 5, $this->storage->paginate(10)['items'][0]->callCount);
    }

    public function test_the_list_summarizes_each_log_without_loading_the_calls(): void
    {
        $this->storage->save($this->context('trace-1', entries: [$this->entry('stripe'), $this->entry('billingo', 'Connection timed out'), $this->entry('stripe')]));

        $summary = $this->storage->paginate(10)['items'][0];

        $this->assertSame('trace-1', $summary->traceId);
        $this->assertSame('POST', $summary->method);
        $this->assertSame('/admin/refunds', $summary->uri);
        $this->assertSame(['stripe', 'billingo'], $summary->services);
        $this->assertTrue($summary->hasError);
        $this->assertSame(3, $summary->callCount);
    }

    public function test_the_list_is_newest_first_and_pages_with_a_cursor(): void
    {
        $now = now()->getTimestamp();
        foreach ([3 => 'trace-oldest', 2 => 'trace-middle', 1 => 'trace-newest'] as $minutesAgo => $traceId) {
            $this->storage->save($this->context($traceId, $now - $minutesAgo * 60, uri: "/{$traceId}"));
        }

        $first = $this->storage->paginate(2);
        $second = $this->storage->paginate(2, $first['nextCursor']);

        $this->assertSame(['trace-newest', 'trace-middle'], array_map(fn ($summary) => $summary->traceId, $first['items']));
        $this->assertNotNull($first['nextCursor']);
        $this->assertSame(['trace-oldest'], array_map(fn ($summary) => $summary->traceId, $second['items']));
        $this->assertNull($second['nextCursor']);
    }

    public function test_the_list_continues_on_the_previous_day(): void
    {
        $this->travelTo(now()->utc()->setTime(0, 30));
        $this->storage->save($this->context('trace-yesterday', now()->subHour()->getTimestamp()));
        $this->storage->save($this->context('trace-today', now()->getTimestamp()));

        $first = $this->storage->paginate(1);
        $second = $this->storage->paginate(1, $first['nextCursor']);

        $this->assertSame('trace-today', $first['items'][0]->traceId);
        $this->assertSame('trace-yesterday', $second['items'][0]->traceId);
        $this->assertNull($second['nextCursor']);
    }

    public function test_an_invalid_cursor_returns_the_first_page(): void
    {
        $this->storage->save($this->context());

        $page = $this->storage->paginate(10, 'not-a-valid-cursor');

        $this->assertCount(1, $page['items']);
    }

    public function test_logs_older_than_the_retention_are_not_listed_even_before_dynamodb_deletes_them(): void
    {
        config(['external-api-log.retention_days' => 7]);
        $this->storage->save($this->context('trace-expired', now()->subDays(7)->subHour()->getTimestamp()));
        $this->storage->save($this->context('trace-kept', now()->subDays(6)->getTimestamp()));

        $traceIds = array_map(fn ($summary) => $summary->traceId, $this->storage->paginate(10)['items']);

        $this->assertSame(['trace-kept'], $traceIds);
    }

    public function test_clear_deletes_every_log_with_its_calls_and_returns_how_many_logs_it_removed(): void
    {
        $this->storage->save($this->context('trace-a'));
        $this->storage->save($this->context('trace-b'));

        $deleted = $this->storage->clear();

        $this->assertSame(2, $deleted);
        $this->assertNull($this->storage->findByTraceId('trace-a'));
        $this->assertSame([], $this->storage->paginate(10)['items']);
    }

    public function test_a_dynamodb_failure_is_reported_instead_of_thrown_by_save_or_report(): void
    {
        Exceptions::fake();
        DynamoDb::shouldReceive('marshalItem')->andThrow(new RuntimeException('DynamoDB is down'));

        $this->storage->saveOrReport($this->context());

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'DynamoDB is down');
    }
}
