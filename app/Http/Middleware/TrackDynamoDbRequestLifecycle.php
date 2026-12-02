<?php

namespace App\Http\Middleware;

use App\Support\DynamoDbAdminLog\DynamoDbLogStorage;
use App\Support\DynamoDbAdminLog\DynamoDbRequestContext;
use App\Support\DynamoDbAdminLog\DynamoDbRequestLogContext;
use App\Support\SqlCacheAdminLog\SqlCacheRequestContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az App\Http\Middleware\TrackSqlCacheRequestLifecycle mintájára,
 * DynamoDB-műveletekhez (lásd
 * App\Support\DynamoDbAdminLog\LoggingDynamoDbClientService, ami a tényleges
 * műveleteket gyűjti a DynamoDbRequestContext-be) - csak nem-production
 * környezetben kapcsolt (lásd bootstrap/app.php).
 *
 * A mentett bejegyzés trace ID-je és start_time-ja szándékosan az SQL/cache
 * napló SqlCacheRequestContext-jéből jön (nem a saját DynamoDbRequestContext-ből) -
 * ezzel ugyanaz a kérés a DB/cache naplóban és a DynamoDB naplóban is
 * UGYANAZT a trace ID-t kapja, amit App\Http\Controllers\Admin\
 * AdminRequestLogController össze tud párosítani az egyesített nézethez.
 * A SqlCacheRequestContext mindig létrejön, amikor ez a middleware fut (a
 * bootstrap/app.php-ban a mi scope-unk - local/staging - a
 * TrackSqlCacheRequestLifecycle nem-production scope-jának részhalmaza).
 */
final class TrackDynamoDbRequestLifecycle
{
    public function __construct(
        private readonly DynamoDbRequestContext $context,
        private readonly SqlCacheRequestContext $sqlCacheContext,
        private readonly DynamoDbLogStorage $storage,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('dynamodb-admin-log.enabled', true)) {
            return;
        }

        if ($request->is('admin*')) {
            return;
        }

        $operations = $this->context->getOperations();
        if (empty($operations)) {
            return;
        }

        $route = $request->route();
        $actionName = $route ? $route->getActionName() : null;
        $startTime = $this->sqlCacheContext->getStartTime();
        $durationMs = (microtime(true) - $startTime) * 1000;

        $logContext = new DynamoDbRequestLogContext(
            $this->sqlCacheContext->getTraceId(),
            $request->method(),
            $request->fullUrl(),
            $actionName,
            $startTime,
            $durationMs,
            $operations,
        );

        $this->storage->save($logContext);
    }
}
