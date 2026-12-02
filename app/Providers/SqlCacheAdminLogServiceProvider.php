<?php

namespace App\Providers;

use App\Enums\CacheLogAction;
use App\Support\SqlCacheAdminLog\CacheLogEntry;
use App\Support\SqlCacheAdminLog\QueryLogEntry;
use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Az SQL/cache admin napló gyűjtése: az SQL-lekérdezéseket és a cache-
 * műveleteket a SqlCacheRequestContext-be teszi, amit a
 * TrackSqlCacheRequestLifecycle middleware terminate()-je ment el.
 *
 * Csak HTTP kérésben gyűjt (a PHPUnit is konzolos kontextus, ott a
 * HTTP-tesztek miatt marad): queue workerben/artisan parancsban semmi nem
 * menti a gyűjtöttet, a singleton viszont a worker teljes élettartama alatt
 * gyűlne (memóriaszivárgás). A gyűjtés az 'enabled' kapcsolóval
 * kapcsolható ki; az admin felület attól függetlenül mindig elérhető.
 */
class SqlCacheAdminLogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SqlCacheRequestContext::class);
        $this->app->singleton(SqlCacheLogStorage::class);
    }

    public function boot(): void
    {
        $isHttpContext = ! $this->app->runningInConsole() || $this->app->runningUnitTests();

        if (config('sql-cache-admin-log.enabled', false) && $isHttpContext) {
            $this->registerEventListeners();
        }
    }

    private function registerEventListeners(): void
    {
        Event::listen(QueryExecuted::class, function (QueryExecuted $event): void {
            if ($this->isInternalAdminRequest()) {
                return;
            }

            $this->context()->addQuery(
                new QueryLogEntry($event->sql, $event->bindings, $event->time, microtime(true), $event->connectionName)
            );
        });

        $cacheEvents = [
            CacheHit::class => CacheLogAction::Hit,
            CacheMissed::class => CacheLogAction::Missed,
            KeyWritten::class => CacheLogAction::Write,
            KeyForgotten::class => CacheLogAction::Forget,
        ];

        foreach ($cacheEvents as $eventClass => $action) {
            Event::listen($eventClass, function (CacheHit|CacheMissed|KeyWritten|KeyForgotten $event) use ($action): void {
                if ($this->isInternalAdminRequest()) {
                    return;
                }

                $this->context()->addCacheOperation(
                    new CacheLogEntry($action, $event->key, $event->tags, microtime(true))
                );
            });
        }
    }

    private function context(): SqlCacheRequestContext
    {
        return $this->app->make(SqlCacheRequestContext::class);
    }

    private function isInternalAdminRequest(): bool
    {
        return request()->is('admin*');
    }
}
