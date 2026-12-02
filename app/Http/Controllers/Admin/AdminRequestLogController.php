<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminActionAudit;
use App\Support\DynamoDbAdminLog\DynamoDbLogStorage;
use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Egyesített nézet: egy kéréshez tartozó SQL/cache (App\Support\SqlCacheAdminLog\*)
 * ÉS DynamoDB (App\Support\DynamoDbAdminLog\*) műveletek egy helyen - lásd
 * App\Http\Middleware\TrackDynamoDbRequestLifecycle docblockja arról, hogy a
 * két napló miért oszt meg egyetlen trace ID-t.
 *
 * Az önálló DB/cache/DynamoDB napló aloldalak (admin.db-log.*,
 * admin.cache-log.*, admin.dynamodb-log.*) megmaradnak - ez egy negyedik,
 * kényelmi nézet, ami a másik hármat egy kérésre összefésülve mutatja.
 */
class AdminRequestLogController extends Controller
{
    public function index(Request $request, SqlCacheLogStorage $storage, DynamoDbLogStorage $dynamoStorage): View
    {
        $perPage = (int) config('sql-cache-admin-log.per_page', 15);
        $page = (int) $request->input('page', 1);

        $paginator = $storage->paginate($perPage, $page);

        // Az oldalon szereplő kérésekhez tartozó DynamoDB-műveletszámot itt,
        // egyben nézzük ki (nem a Blade-ben, kérésenként) - findByTraceIds()
        // EGYETLEN könyvtárlistázással oldja fel az összeset, nem N×
        // findByTraceId()-vel (ami N× teljes fájlrendszer-szkennelést
        // jelentene egy oldalnyi sorra).
        $traceIds = array_map(fn ($item) => $item->traceId, $paginator->items());
        $dynamoContexts = $dynamoStorage->findByTraceIds($traceIds);

        $dynamoCounts = [];
        foreach ($paginator as $item) {
            $dynamoCounts[$item->traceId] = isset($dynamoContexts[$item->traceId])
                ? count($dynamoContexts[$item->traceId]->operations)
                : 0;
        }

        return view('admin.request-log.index', [
            'paginator' => $paginator,
            'dynamoCounts' => $dynamoCounts,
        ]);
    }

    public function show(string $traceId, SqlCacheLogStorage $storage, DynamoDbLogStorage $dynamoStorage): View
    {
        $context = $storage->findByTraceId($traceId);

        if (! $context) {
            abort(404);
        }

        return view('admin.request-log.show', [
            'context' => $context,
            'dynamoContext' => $dynamoStorage->findByTraceId($traceId),
        ]);
    }

    /**
     * Ez a nézet a SqlCacheLogStorage (SQL/cache napló) ÉS
     * a DynamoDbLogStorage adatait fésüli össze (lásd az osztály tetejéni
     * docblockot) - "Összes törlése" itt ezért MINDKÉT alatta lévő tárolót
     * kiüríti, nem csak az egyiket. A SqlCacheLogStorage::clear()-t az
     * admin.db-log/cache-log index oldalak saját "Összes törlése" gombja is
     * ugyanígy hívja - lásd ott, hogy ez a két napló ugyanazt a fájlrendszeres
     * tárolót osztja.
     */
    public function clear(SqlCacheLogStorage $storage, DynamoDbLogStorage $dynamoStorage): RedirectResponse
    {
        $deletedDb = $storage->clear();
        $deletedDynamo = $dynamoStorage->clear();
        AdminActionAudit::logCleared('request-log', ['db' => $deletedDb, 'dynamodb' => $deletedDynamo]);

        return redirect()->route('admin.request-log.index')
            ->with('success', __('admin.request_log.cleared', ['db' => $deletedDb, 'dynamodb' => $deletedDynamo]));
    }
}
