<?php

namespace Tests\Feature;

use App\Enums\CacheLogAction;
use App\Http\Middleware\TrackSqlCacheRequestLifecycle;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Providers\SqlCacheAdminLogServiceProvider;
use App\Support\SqlCacheAdminLog\CacheLogEntry;
use App\Support\SqlCacheAdminLog\QueryLogEntry;
use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use App\Support\SqlCacheAdminLog\SqlCacheRequestLogContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Az SQL/cache admin napló: gyűjtés (SqlCacheAdminLogServiceProvider),
 * mentés (TrackSqlCacheRequestLifecycle + SqlCacheLogStorage) és az admin
 * oldalak (admin.dashboard, admin.db-log.*, admin.cache-log.*).
 */
class SqlCacheAdminLogTest extends TestCase
{
    use RefreshDatabase;

    private string $storagePath;

    protected function setUp(): void
    {
        parent::setUp();

        // Saját, ideiglenes könyvtár - a valódi storage/sql-cache-admin-log/-ot
        // soha nem érintjük teszt közben.
        $this->storagePath = storage_path('framework/testing/sql-cache-admin-log-test');
        File::deleteDirectory($this->storagePath);
        config(['sql-cache-admin-log.storage_path' => $this->storagePath]);
        $this->app->forgetInstance(SqlCacheLogStorage::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storagePath);

        parent::tearDown();
    }

    private function storage(): SqlCacheLogStorage
    {
        return $this->app->make(SqlCacheLogStorage::class);
    }

    private function logContext(string $traceId = 'trace-1', string $uri = 'http://localhost/probe'): SqlCacheRequestLogContext
    {
        return new SqlCacheRequestLogContext(
            $traceId,
            'GET',
            $uri,
            'App\\Http\\Controllers\\ProbeController@index',
            microtime(true),
            12.5,
            [
                new QueryLogEntry('select * from users where id = ?', [1], 1.2, microtime(true), 'mysql'),
                new QueryLogEntry('select 1', [], 0.4, microtime(true), 'locations'),
            ],
            [new CacheLogEntry(CacheLogAction::Hit, 'auth_user:1', [], microtime(true))],
        );
    }

    public function test_the_admin_dashboard_is_available_while_the_profiler_is_disabled(): void
    {
        $this->assertFalse((bool) config('sql-cache-admin-log.enabled'));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_the_admin_pages_require_an_admin(): void
    {
        $this->get(route('admin.db-log.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.cache-log.index'))
            ->assertForbidden();
    }

    public function test_the_lifecycle_middleware_saves_the_request_with_its_collected_entries(): void
    {
        config(['sql-cache-admin-log.enabled' => true]);

        $context = $this->app->make(SqlCacheRequestContext::class);
        $context->addQuery(new QueryLogEntry('select 1', [], 0.5, microtime(true), 'mysql'));
        $context->addCacheOperation(new CacheLogEntry(CacheLogAction::Write, 'k', [], microtime(true)));

        Route::middleware('web')->get('/sql-cache-log-probe', fn () => response('ok'))
            ->middleware(TrackSqlCacheRequestLifecycle::class);

        $this->get('/sql-cache-log-probe')->assertOk();

        $paginator = $this->storage()->paginate(15, 1);
        $this->assertSame(1, $paginator->total());

        /** @var SqlCacheRequestLogContext $log */
        $log = $paginator->items()[0];
        $this->assertStringContainsString('/sql-cache-log-probe', $log->uri);
        $this->assertSame($context->getTraceId(), $log->traceId);
        $this->assertCount(1, $log->queries);
        $this->assertCount(1, $log->cacheOperations);
    }

    public function test_nothing_is_saved_while_the_profiler_is_disabled(): void
    {
        Route::middleware('web')->get('/sql-cache-log-probe', fn () => response('ok'))
            ->middleware(TrackSqlCacheRequestLifecycle::class);

        $this->get('/sql-cache-log-probe')->assertOk();

        $this->assertSame(0, $this->storage()->paginate(15, 1)->total());
    }

    public function test_admin_requests_are_not_saved(): void
    {
        config(['sql-cache-admin-log.enabled' => true]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.cache-log.index'))
            ->assertOk();

        Route::middleware('web')->get('/admin/sql-cache-log-probe', fn () => response('ok'))
            ->middleware(TrackSqlCacheRequestLifecycle::class);
        $this->get('/admin/sql-cache-log-probe')->assertOk();

        $this->assertSame(0, $this->storage()->paginate(15, 1)->total());
    }

    public function test_the_provider_collects_queries_and_cache_operations_when_enabled(): void
    {
        config(['sql-cache-admin-log.enabled' => true]);
        (new SqlCacheAdminLogServiceProvider($this->app))->boot();

        DB::select('select 1 as one');
        Cache::put('probe-key', 1, 60);
        Cache::get('probe-key');
        Cache::get('missing-probe-key');
        Cache::forget('probe-key');

        $context = $this->app->make(SqlCacheRequestContext::class);

        $this->assertNotEmpty(array_filter($context->getQueries(), fn (QueryLogEntry $q) => $q->sql === 'select 1 as one'));

        $actionsByKey = [];
        foreach ($context->getCacheOperations() as $operation) {
            $actionsByKey[$operation->key][] = $operation->action;
        }

        $this->assertSame([CacheLogAction::Write, CacheLogAction::Hit, CacheLogAction::Forget], $actionsByKey['probe-key']);
        $this->assertSame([CacheLogAction::Missed], $actionsByKey['missing-probe-key']);
    }

    public function test_the_provider_collects_nothing_while_disabled(): void
    {
        (new SqlCacheAdminLogServiceProvider($this->app))->boot();

        DB::select('select 1 as one');

        $this->assertSame([], $this->app->make(SqlCacheRequestContext::class)->getQueries());
    }

    public function test_the_storage_round_trips_a_log_context(): void
    {
        $this->storage()->save($this->logContext('abc-123'));

        $found = $this->storage()->findByTraceId('abc-123');

        $this->assertNotNull($found);
        $this->assertSame('GET', $found->method);
        $this->assertCount(2, $found->queries);
        $this->assertSame(CacheLogAction::Hit, $found->cacheOperations[0]->action);
        $this->assertSame(['mysql', 'locations'], $found->distinctConnections());
        $this->assertNull($this->storage()->findByTraceId('missing'));
    }

    public function test_the_storage_is_empty_without_a_directory(): void
    {
        $this->assertSame(0, $this->storage()->paginate(15, 1)->total());
        $this->assertNull($this->storage()->findByTraceId('x'));
        $this->assertSame(0, $this->storage()->clear());
        $this->assertSame(0, $this->storage()->prune(7));
    }

    public function test_the_db_log_pages_list_show_and_clear_the_log(): void
    {
        $admin = User::factory()->admin()->create();
        $this->storage()->save($this->logContext('trace-db'));

        $this->actingAs($admin)->get(route('admin.db-log.index'))
            ->assertOk()
            ->assertSee('/probe')
            ->assertSee(route('admin.db-log.show', 'trace-db'), false);

        $this->actingAs($admin)->get(route('admin.db-log.show', 'trace-db'))
            ->assertOk()
            ->assertSee('select * from users where id = ?');

        $this->actingAs($admin)->get(route('admin.db-log.show', 'nope'))->assertNotFound();

        $this->actingAs($admin)->delete(route('admin.db-log.clear'))
            ->assertRedirect(route('admin.db-log.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, $this->storage()->paginate(15, 1)->total());
    }

    public function test_the_cache_log_pages_list_show_and_clear_the_log(): void
    {
        $admin = User::factory()->admin()->create();
        $this->storage()->save($this->logContext('trace-cache'));

        $this->actingAs($admin)->get(route('admin.cache-log.index'))
            ->assertOk()
            ->assertSee(route('admin.cache-log.show', 'trace-cache'), false);

        $this->actingAs($admin)->get(route('admin.cache-log.show', 'trace-cache'))
            ->assertOk()
            ->assertSee('auth_user:1');

        $this->actingAs($admin)->delete(route('admin.cache-log.clear'))
            ->assertRedirect(route('admin.cache-log.index'));

        $this->assertSame(0, $this->storage()->paginate(15, 1)->total());
    }

    public function test_a_billing_admin_cannot_open_the_superadmin_logs(): void
    {
        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.db-log.index'))
            ->assertForbidden();
    }

    public function test_clearing_a_log_is_audited_with_the_admin_and_the_deleted_count(): void
    {
        $admin = User::factory()->admin()->create();
        $this->storage()->save($this->logContext('trace-audit'));
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($admin)->delete(route('admin.db-log.clear'))->assertRedirect(route('admin.db-log.index'));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_log_cleared'
            && $job->auditableType === 'AdminLog'
            && $job->auditableId === 'db-log'
            && $job->userId === $admin->id
            && $job->newValues === ['deleted' => ['db' => 1]]);
    }
}
