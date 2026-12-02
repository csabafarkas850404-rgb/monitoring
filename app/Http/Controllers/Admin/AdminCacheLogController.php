<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminActionAudit;
use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * A cache-műveletek kérésenkénti admin naplója (lásd
 * App\Support\SqlCacheAdminLog\SqlCacheLogStorage).
 */
class AdminCacheLogController extends Controller
{
    public function index(Request $request, SqlCacheLogStorage $storage): View
    {
        $perPage = (int) config('sql-cache-admin-log.per_page', 15);
        $page = (int) $request->input('page', 1);

        return view('admin.cache-log.index', [
            'paginator' => $storage->paginate($perPage, $page),
        ]);
    }

    public function show(string $traceId, SqlCacheLogStorage $storage): View
    {
        $context = $storage->findByTraceId($traceId);

        if (! $context) {
            abort(404);
        }

        return view('admin.cache-log.show', ['context' => $context]);
    }

    /**
     * FONTOS: lásd AdminDbLogController::clear() docblockja - a DB- és a
     * Cache-napló ugyanazt a tárolót osztja, ez a törlés a DB-lekérdezés
     * naplót is kiüríti.
     */
    public function clear(SqlCacheLogStorage $storage): RedirectResponse
    {
        $deleted = $storage->clear();
        AdminActionAudit::logCleared('cache-log', ['db' => $deleted]);

        return redirect()->route('admin.cache-log.index')
            ->with('success', __('sql-cache-admin-log.cleared', ['count' => $deleted]));
    }
}
