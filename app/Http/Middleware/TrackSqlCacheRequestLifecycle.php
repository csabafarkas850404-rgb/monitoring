<?php

namespace App\Http\Middleware;

use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use App\Support\SqlCacheAdminLog\SqlCacheRequestLogContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A kérés közben gyűjtött SQL-lekérdezéseket és cache-műveleteket menti el a
 * kérés végén (terminate()), az admin SQL/cache naplóhoz - lásd
 * App\Providers\SqlCacheAdminLogServiceProvider (a gyűjtés) és
 * App\Support\SqlCacheAdminLog\SqlCacheLogStorage (a mentés). Csak
 * nem-production környezetben kapcsolt (lásd bootstrap/app.php), és a
 * config('sql-cache-admin-log.enabled') is kikapcsolhatja.
 *
 * Az admin oldalak saját kérései nem kerülnek a naplóba.
 */
final class TrackSqlCacheRequestLifecycle
{
    public function __construct(
        private readonly SqlCacheRequestContext $context,
        private readonly SqlCacheLogStorage $storage,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('sql-cache-admin-log.enabled', true)) {
            return;
        }

        if ($request->is('admin*')) {
            return;
        }

        $route = $request->route();
        $actionName = $route ? $route->getActionName() : null;
        $durationMs = (microtime(true) - $this->context->getStartTime()) * 1000;

        $this->storage->save(new SqlCacheRequestLogContext(
            $this->context->getTraceId(),
            $request->method(),
            $request->fullUrl(),
            $actionName,
            $this->context->getStartTime(),
            $durationMs,
            $this->context->getQueries(),
            $this->context->getCacheOperations(),
        ));
    }
}
