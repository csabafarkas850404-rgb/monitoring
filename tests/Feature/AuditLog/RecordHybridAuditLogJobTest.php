<?php

namespace Tests\Feature\AuditLog;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\DynamoAuditLog;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RecordHybridAuditLogJobTest extends TestCase
{
    use RefreshDatabase;

    private array $createdAuditableKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Tiszta lappal induljon minden teszt - ne maradjon bejegyzés egy
        // korábbi (esetleg hibásan megszakadt) tesztfutásból a pufferben.
        Redis::del(RecordHybridAuditLogJob::S3_BUFFER_KEY);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdAuditableKeys as $key) {
            DynamoAuditLog::where('auditable_key', $key)->get()->each(fn (DynamoAuditLog $item) => $item->delete());
        }

        Redis::del(RecordHybridAuditLogJob::S3_BUFFER_KEY);

        parent::tearDown();
    }

    public function test_handle_writes_the_item_to_dynamodb_with_the_correct_composite_key_and_ttl(): void
    {
        Storage::fake('s3_audits');

        $auditableKey = 'App\\Models\\TestEntity#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;

        $timestamp = now()->toRfc3339String(true);

        (new RecordHybridAuditLogJob(
            auditableType: $type,
            auditableId: $id,
            event: 'updated',
            userId: 42,
            ipAddress: '203.0.113.7',
            oldValues: ['status' => 'pending'],
            newValues: ['status' => 'confirmed'],
            timestamp: $timestamp,
        ))->handle();

        $items = DynamoAuditLog::where('auditable_key', $auditableKey)->get();

        $this->assertCount(1, $items);
        $item = $items->first();

        $this->assertSame($type, $item->auditable_type);
        $this->assertSame($id, $item->auditable_id);
        $this->assertSame('updated', $item->event);
        $this->assertSame(42, $item->user_id);
        $this->assertSame('203.0.113.7', $item->ip_address);
        $this->assertSame(['status' => 'pending'], $item->old_values);
        $this->assertSame(['status' => 'confirmed'], $item->new_values);
        $this->assertStringStartsWith($timestamp, $item->sort_key);
        $this->assertSame($timestamp, $item->created_at);
        // Nem bejelentkezés - a ritka (sparse) day_shard GSI-be nem kerül be.
        $this->assertNull($item->day_shard);

        $expectedTtl = now()->parse($timestamp)->addDays(30)->timestamp;
        $this->assertEqualsWithDelta($expectedTtl, $item->ttl, 2);
    }

    /**
     * A day_shard GSI-t csak a bejelentkezések számlálása olvassa
     * (DailyDigestService::countLogins()) - csak ezek kapják meg a kulcsot.
     */
    public function test_handle_puts_only_login_events_into_the_day_shard_index(): void
    {
        $auditableKey = 'App\\Models\\User#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;
        $timestamp = '2026-03-15T10:30:00+00:00';

        (new RecordHybridAuditLogJob(
            auditableType: $type,
            auditableId: $id,
            event: 'login',
            userId: 42,
            ipAddress: null,
            oldValues: [],
            newValues: [],
            timestamp: $timestamp,
        ))->handle();

        $item = DynamoAuditLog::where('auditable_key', $auditableKey)->get()->first();
        $this->assertMatchesRegularExpression('/^2026-03-15#\d$/', $item->day_shard);
    }

    /**
     * A queue a retryt a szerializált payloadból futtatja - ugyanazt az
     * eseményt nem írhatja be másodszor, új azonosítóval.
     */
    public function test_retried_job_overwrites_the_same_item_instead_of_writing_a_duplicate(): void
    {
        Storage::fake('s3_audits');
        $auditableKey = 'App\\Models\\User#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;
        $job = new RecordHybridAuditLogJob(
            auditableType: $type,
            auditableId: $id,
            event: 'login',
            userId: 42,
            ipAddress: null,
            oldValues: [],
            newValues: [],
            timestamp: '2026-03-15T10:30:00+00:00',
        );
        $job->handle();

        unserialize(serialize($job))->handle();

        $items = DynamoAuditLog::where('auditable_key', $auditableKey)->get();
        $this->assertCount(1, $items);

        $bufferedAuditIds = array_map(
            fn (string $entry) => json_decode($entry, true)['audit_id'],
            Redis::lrange(RecordHybridAuditLogJob::S3_BUFFER_KEY, 0, -1),
        );
        $this->assertSame([$items->first()->audit_id, $items->first()->audit_id], $bufferedAuditIds);
    }

    public function test_handle_buffers_the_event_in_redis_instead_of_writing_to_s3_directly(): void
    {
        Storage::fake('s3_audits');

        $auditableKey = 'App\\Models\\TestEntity#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;

        (new RecordHybridAuditLogJob(
            auditableType: $type,
            auditableId: $id,
            event: 'created',
            userId: null,
            ipAddress: null,
            oldValues: [],
            newValues: ['name' => 'Teszt'],
            timestamp: '2026-03-15T10:30:00+00:00',
        ))->handle();

        // A handle() nem ír közvetlenül S3-ra (lásd RecordHybridAuditLogJob
        // docblockja) - ehelyett a payload a Redis pufferbe kerül, amit a
        // FlushAuditLogsToS3Command ürít ki (lásd a következő teszt).
        $this->assertSame(1, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));

        $buffered = json_decode(Redis::lindex(RecordHybridAuditLogJob::S3_BUFFER_KEY, 0), true);
        $this->assertSame($type, $buffered['auditable_type']);
        $this->assertSame('created', $buffered['event']);
        $this->assertSame(['name' => 'Teszt'], $buffered['new_values']);

        Storage::disk('s3_audits')->assertDirectoryEmpty('audits');
    }

    public function test_flush_command_writes_a_hive_partitioned_batch_object_to_s3(): void
    {
        Storage::fake('s3_audits');

        $auditableKey = 'App\\Models\\TestEntity#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;

        // Két esemény ugyanazon a napon - egyetlen batch objektumba kell,
        // hogy kerüljenek (ez a lényege a pufferelésnek: nem eseményenként
        // külön S3 objektum).
        foreach (['created', 'updated'] as $event) {
            (new RecordHybridAuditLogJob(
                auditableType: $type,
                auditableId: $id,
                event: $event,
                userId: null,
                ipAddress: null,
                oldValues: [],
                newValues: ['name' => 'Teszt'],
                timestamp: '2026-03-15T10:30:00+00:00',
            ))->handle();
        }

        $this->assertSame(2, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));

        Artisan::call('audit-logs:flush-s3');

        $files = Storage::disk('s3_audits')->allFiles('audits/year=2026/month=03/day=15');
        $this->assertCount(1, $files);

        $lines = array_filter(explode("\n", trim(Storage::disk('s3_audits')->get($files[0]))));
        $this->assertCount(2, $lines);

        $decoded = array_map(fn (string $line) => json_decode($line, true), $lines);
        $this->assertSame(['created', 'updated'], array_column($decoded, 'event'));

        // A puffer kiürült, a flush nem hagy vissza feldolgozott elemeket.
        $this->assertSame(0, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));
    }

    /**
     * Egy futtatás a teljes puffert kiüríti, nem csak az első (5000-es)
     * adagot - különben 5 percenként 5000 eseménynél nagyobb forgalom
     * mellett a puffer korlátlanul nőne.
     */
    public function test_flush_command_drains_a_buffer_larger_than_one_batch_in_a_single_run(): void
    {
        Storage::fake('s3_audits');
        $entry = json_encode(['audit_id' => 'x', 'event' => 'login', 'created_at' => '2026-03-15T10:30:00+00:00']);
        Redis::rpush(RecordHybridAuditLogJob::S3_BUFFER_KEY, ...array_fill(0, 5001, $entry));

        Artisan::call('audit-logs:flush-s3');

        $this->assertSame(0, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));
        $files = Storage::disk('s3_audits')->allFiles('audits/year=2026/month=03/day=15');
        $this->assertCount(2, $files);
        $lineCounts = array_map(fn (string $file) => count(array_filter(explode("\n", Storage::disk('s3_audits')->get($file)))), $files);
        sort($lineCounts);
        $this->assertSame([1, 5000], $lineCounts);
    }

    /**
     * Ezredmásodperces created_at nélkül az egy másodpercen belüli események
     * (pl. created + updated) sorrendje véletlenszerű lenne (a sort_key
     * ugyanazzal a másodperccel kezdődne, utána a véletlen audit_id jön).
     */
    public function test_audit_log_service_orders_events_within_the_same_second(): void
    {
        $auditableKey = 'App\\Models\\TestEntity#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;

        foreach (['created' => '2026-03-15T10:30:00.100+00:00', 'updated' => '2026-03-15T10:30:00.200+00:00'] as $event => $timestamp) {
            (new RecordHybridAuditLogJob($type, $id, $event, null, null, [], [], $timestamp))->handle();
        }

        $history = (new AuditLogService)->historyFor($type, $id);

        $this->assertSame(['updated', 'created'], $history->pluck('event')->all());
    }

    /**
     * Ha a DynamoDB-írás minden próbálkozásnál elhasalt, a handle() a
     * Redis-pufferig el sem jutott - a failed()-nek legalább az S3-
     * archívumba be kell tennie az eseményt.
     */
    public function test_a_finally_failed_job_still_buffers_the_event_for_the_s3_archive(): void
    {
        $job = new RecordHybridAuditLogJob(
            auditableType: 'App\\Models\\TestEntity',
            auditableId: '1',
            event: 'updated',
            userId: null,
            ipAddress: null,
            oldValues: [],
            newValues: [],
            timestamp: '2026-03-15T10:30:00.000+00:00',
        );

        $job->failed(new RuntimeException('DynamoDB nem elérhető'));

        $buffered = json_decode(Redis::lindex(RecordHybridAuditLogJob::S3_BUFFER_KEY, 0), true);
        $this->assertSame(1, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));
        $this->assertSame($job->auditId, $buffered['audit_id']);
    }

    public function test_audit_log_service_returns_history_for_an_entity_in_descending_order(): void
    {
        Storage::fake('s3_audits');

        $auditableKey = 'App\\Models\\TestEntity#'.uniqid('id-', true);
        [$type, $id] = explode('#', $auditableKey, 2);
        $this->createdAuditableKeys[] = $auditableKey;

        $base = now()->subMinutes(10);

        foreach (['created', 'updated', 'deleted'] as $i => $event) {
            (new RecordHybridAuditLogJob(
                auditableType: $type,
                auditableId: $id,
                event: $event,
                userId: 1,
                ipAddress: '127.0.0.1',
                oldValues: [],
                newValues: [],
                timestamp: $base->clone()->addMinutes($i)->toIso8601String(),
            ))->handle();
        }

        $history = (new AuditLogService)->historyFor($type, $id);

        $this->assertCount(3, $history);
        $this->assertSame(['deleted', 'updated', 'created'], $history->pluck('event')->all());
    }
}
