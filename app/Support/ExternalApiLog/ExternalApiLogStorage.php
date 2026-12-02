<?php

namespace App\Support\ExternalApiLog;

use App\Models\DynamoExternalApiLog;
use App\Support\DynamoBatchDelete;
use App\Support\DynamoBatchWrite;
use App\Support\DynamoDayBuckets;
use App\Support\DynamoDbPaginator;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A külső API (Stripe/Billingo) admin napló tárolása DynamoDB-ben - a
 * tábla felépítését, a kulcsokat és a GSI-t lásd App\Models\
 * DynamoExternalApiLog. App\Providers\ExternalApiLogServiceProvider
 * singletonként köti be.
 *
 * A megőrzési időt a DynamoDB TTL adja (config('external-api-log.
 * retention_days'), alapból 7 nap, EXTERNAL_API_LOG_RETENTION_DAYS): minden
 * elem 'ttl' attribútumot kap. A lejárt elemeket a DynamoDB csak késve
 * (napokon belül) törli, ezért a lista a megőrzési időnél régebbi
 * bejegyzéseket szűri (lásd paginate()).
 *
 * A mentés nem tranzakció: előbb a hívások, UTOLSÓNAK a kérés-összefoglaló
 * elem íródik - a lista csak ezt látja, tehát egy félbeszakadt mentés
 * nem hagy csonka bejegyzést a listában (az árva hívás-elemeket a TTL
 * takarítja).
 */
final class ExternalApiLogStorage
{
    /**
     * Egy kérés/job legfeljebb ennyi hívását mentjük (a többit csak a
     * meta-elem 'entries_omitted' számlálója jelzi) - pl. egy reconciliation
     * job több száz Billingo-hívása ne növelje korlátlanul az írási költséget.
     */
    public const int MAX_ENTRIES = 100;

    /**
     * Egy header-/body-érték legfeljebb ennyi bájtját mentjük (a DynamoDB
     * elemkorlátja 400 KB, és egy Stripe-lista válasz nagy lehet).
     */
    public const int MAX_BODY_BYTES = 32768;

    public function save(ExternalApiRequestLogContext $context): void
    {
        $ttl = now()->addDays($this->retentionDays())->getTimestamp();
        $saved = array_slice($context->entries, 0, self::MAX_ENTRIES);
        $omitted = count($context->entries) - count($saved);

        $items = [];

        foreach ($saved as $index => $entry) {
            $items[] = $this->entryItem($context->traceId, $index + 1, $entry, $ttl);
        }

        $items[] = $this->metaItem($context, count($saved), $omitted, $ttl);

        DynamoBatchWrite::send(new DynamoExternalApiLog, collect($items)->map(fn (array $item) => [
            'PutRequest' => ['Item' => DynamoDb::marshalItem($item)],
        ]));
    }

    /**
     * Mentés úgy, hogy egy DynamoDB-hiba SOSEM törheti meg a hívót (a kérés
     * terminate()-jét, a queue job feldolgozását): a hiba az error-reporterbe
     * kerül, a napló egyszerűen kimarad.
     */
    public function saveOrReport(ExternalApiRequestLogContext $context): void
    {
        try {
            $this->save($context);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * A lista egy oldala, legújabb elöl. Kurzor-alapú: a DynamoDB-nek nincs
     * offset/összesített darabszáma, ezért a nézet csak "következő oldal"
     * hivatkozást kap.
     *
     * @param  string|null  $cursor  az előző oldal 'nextCursor' értéke (érvénytelen értéket figyelmen kívül hagy)
     * @return array{items: list<ExternalApiLogSummary>, nextCursor: string|null}
     */
    public function paginate(int $perPage, ?string $cursor = null): array
    {
        $prototype = new DynamoExternalApiLog;
        $client = $prototype->getClient();
        $retentionDays = $this->retentionDays();
        $now = now()->utc();
        $days = array_reverse(DynamoDayBuckets::between($now->copy()->subDays($retentionDays), $now));
        $oldestAllowed = sprintf('%016d', ($now->getTimestamp() - $retentionDays * 86400) * 1_000_000);

        $dayIndex = 0;
        $startKey = null;

        if ($decoded = $this->decodeCursor($cursor, $days)) {
            $dayIndex = array_search($decoded['day_bucket'], $days, true);
            $startKey = DynamoDb::marshalItem([
                'trace_id' => $decoded['trace_id'],
                'sort_key' => DynamoExternalApiLog::META_SORT_KEY,
                'day_bucket' => $decoded['day_bucket'],
                'started_key' => $decoded['started_key'],
            ]);
        }

        // Egy elemmel többet kérünk, mint az oldal mérete: ebből tudjuk, van-e
        // következő oldal (a DynamoDB a Limit elérésekor akkor is ad
        // LastEvaluatedKey-t, ha már nincs több elem).
        $rows = [];

        for (; $dayIndex < count($days) && count($rows) <= $perPage; $dayIndex++) {
            $params = [
                'TableName' => $prototype->getTable(),
                'IndexName' => DynamoExternalApiLog::DAY_BUCKET_INDEX,
                'KeyConditionExpression' => 'day_bucket = :day AND started_key >= :oldest',
                'ExpressionAttributeValues' => DynamoDb::marshalItem([':day' => $days[$dayIndex], ':oldest' => $oldestAllowed]),
                'ScanIndexForward' => false,
                'Limit' => $perPage + 1 - count($rows),
            ];

            if ($startKey !== null) {
                $params['ExclusiveStartKey'] = $startKey;
                $startKey = null;
            }

            foreach ($client->query($params)['Items'] as $raw) {
                $rows[] = DynamoDb::unmarshalItem($raw);
            }
        }

        $hasNextPage = count($rows) > $perPage;
        $pageRows = array_slice($rows, 0, $perPage);

        return [
            'items' => array_map($this->toSummary(...), $pageRows),
            'nextCursor' => $hasNextPage ? $this->encodeCursor(end($pageRows)) : null,
        ];
    }

    public function findByTraceId(string $traceId): ?ExternalApiRequestLogContext
    {
        $prototype = new DynamoExternalApiLog;

        $rows = DynamoDbPaginator::each($prototype->getClient(), 'query', [
            'TableName' => $prototype->getTable(),
            'KeyConditionExpression' => 'trace_id = :trace',
            'ExpressionAttributeValues' => DynamoDb::marshalItem([':trace' => $traceId]),
        ]);

        $meta = null;
        $entries = [];

        foreach ($rows as $raw) {
            $item = DynamoDb::unmarshalItem($raw);

            if ($item['sort_key'] === DynamoExternalApiLog::META_SORT_KEY) {
                $meta = $item;
            } else {
                $entries[] = $this->toEntry($item);
            }
        }

        if ($meta === null) {
            return null;
        }

        return new ExternalApiRequestLogContext(
            traceId: $meta['trace_id'],
            method: $meta['method'],
            uri: $meta['uri'],
            actionName: $meta['action_name'] ?? null,
            startTime: (float) $meta['start_time'],
            durationMs: (float) $meta['duration_ms'],
            entries: $entries,
            entriesOmitted: (int) ($meta['entries_omitted'] ?? 0),
        );
    }

    /**
     * Az összes naplóbejegyzés törlése (admin "Összes törlése").
     *
     * @return int a törölt kérés-bejegyzések (nem a hívások) száma
     */
    public function clear(): int
    {
        $prototype = new DynamoExternalApiLog;
        $keys = [];
        $logs = 0;

        $rows = DynamoDbPaginator::each($prototype->getClient(), 'scan', [
            'TableName' => $prototype->getTable(),
            'ProjectionExpression' => 'trace_id, sort_key',
        ]);

        foreach ($rows as $raw) {
            $key = DynamoDb::unmarshalItem($raw);
            $keys[] = $key;

            if ($key['sort_key'] === DynamoExternalApiLog::META_SORT_KEY) {
                $logs++;
            }
        }

        DynamoBatchDelete::keys($prototype, $keys);

        return $logs;
    }

    private function retentionDays(): int
    {
        return max(1, (int) config('external-api-log.retention_days', 7));
    }

    /**
     * @return array<string, mixed>
     */
    private function metaItem(ExternalApiRequestLogContext $context, int $savedCount, int $omitted, int $ttl): array
    {
        $services = array_values(array_unique(array_map(fn (ExternalApiLogEntry $entry) => $entry->service, $context->entries)));
        $hasError = collect($context->entries)->contains(fn (ExternalApiLogEntry $entry) => $entry->error !== null);

        return array_filter([
            'trace_id' => $context->traceId,
            'sort_key' => DynamoExternalApiLog::META_SORT_KEY,
            'day_bucket' => Carbon::createFromTimestamp((int) $context->startTime, 'UTC')->toDateString(),
            'started_key' => sprintf('%016d', (int) round($context->startTime * 1_000_000)),
            'method' => $context->method,
            'uri' => $context->uri,
            'action_name' => $context->actionName,
            'start_time' => $context->startTime,
            'duration_ms' => $context->durationMs,
            'entry_count' => $savedCount + $omitted,
            'entries_omitted' => $omitted > 0 ? $omitted : null,
            'services' => $services,
            'has_error' => $hasError,
            'ttl' => $ttl,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function entryItem(string $traceId, int $position, ExternalApiLogEntry $entry, int $ttl): array
    {
        return array_filter([
            'trace_id' => $traceId,
            'sort_key' => sprintf('%06d', $position),
            'service' => $entry->service,
            'direction' => $entry->direction,
            'method' => $entry->method,
            'url' => $entry->url,
            'request_headers' => $this->encodeHeaders($entry->requestHeaders),
            'request_body' => $this->text($entry->requestBody),
            'response_status' => $entry->responseStatus,
            'response_headers' => $this->encodeHeaders($entry->responseHeaders),
            'response_body' => $this->text($entry->responseBody),
            'time_ms' => $entry->timeMs,
            'timestamp' => $entry->timestamp,
            'error' => $this->text($entry->error),
            'ip_address' => $entry->ipAddress,
            'ttl' => $ttl,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * A DynamoDB string-attribútuma csak érvényes UTF-8 lehet, és üres sem -
     * a hívások tartalma kívülről jön (bináris válasz, levágott többbájtos
     * karakter), ezért itt tisztítjuk és csonkoljuk.
     */
    private function text(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');

        if (strlen($value) <= self::MAX_BODY_BYTES) {
            return $value;
        }

        return mb_strcut($value, 0, self::MAX_BODY_BYTES, 'UTF-8')
            .sprintf("\n… [csonkolva: %d bájtból az első %d]", strlen($value), self::MAX_BODY_BYTES);
    }

    /**
     * @param  array<string, string|list<string>>  $headers
     */
    private function encodeHeaders(array $headers): ?string
    {
        if ($headers === []) {
            return null;
        }

        return json_encode($headers, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeHeaders(?string $json): array
    {
        return $json === null ? [] : (json_decode($json, true) ?: []);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function toEntry(array $item): ExternalApiLogEntry
    {
        return new ExternalApiLogEntry(
            service: $item['service'],
            direction: $item['direction'],
            method: $item['method'],
            url: $item['url'],
            requestHeaders: $this->decodeHeaders($item['request_headers'] ?? null),
            requestBody: $item['request_body'] ?? null,
            responseStatus: isset($item['response_status']) ? (int) $item['response_status'] : null,
            responseHeaders: $this->decodeHeaders($item['response_headers'] ?? null),
            responseBody: $item['response_body'] ?? null,
            timeMs: (float) $item['time_ms'],
            timestamp: (float) $item['timestamp'],
            error: $item['error'] ?? null,
            ipAddress: $item['ip_address'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function toSummary(array $meta): ExternalApiLogSummary
    {
        return new ExternalApiLogSummary(
            traceId: $meta['trace_id'],
            method: $meta['method'],
            uri: $meta['uri'],
            actionName: $meta['action_name'] ?? null,
            startTime: (float) $meta['start_time'],
            durationMs: (float) $meta['duration_ms'],
            services: array_values($meta['services'] ?? []),
            hasError: (bool) ($meta['has_error'] ?? false),
            callCount: (int) ($meta['entry_count'] ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function encodeCursor(array $meta): string
    {
        return rtrim(strtr(base64_encode(json_encode([
            $meta['day_bucket'],
            $meta['started_key'],
            $meta['trace_id'],
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * A kurzor a lekérdezési stringből jön, ezért szigorúan ellenőrizzük:
     * hibás vagy a megőrzési időn kívüli napra mutató kurzor az első oldalt
     * adja.
     *
     * @param  list<string>  $days  a lista napjai (legújabb elöl)
     * @return array{day_bucket: string, started_key: string, trace_id: string}|null
     */
    private function decodeCursor(?string $cursor, array $days): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($decoded) || count($decoded) !== 3 || ! array_is_list($decoded)) {
            return null;
        }

        [$day, $startedKey, $traceId] = $decoded;

        if (! is_string($day) || ! in_array($day, $days, true)
            || ! is_string($startedKey) || ! preg_match('/^\d{16}$/', $startedKey)
            || ! is_string($traceId) || ! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $traceId)) {
            return null;
        }

        return ['day_bucket' => $day, 'started_key' => $startedKey, 'trace_id' => $traceId];
    }
}
