<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminActionAudit;
use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Az SQL-lekérdezések kérésenkénti admin naplója (lásd
 * App\Support\SqlCacheAdminLog\SqlCacheLogStorage).
 */
class AdminDbLogController extends Controller
{
    public function index(Request $request, SqlCacheLogStorage $storage): View
    {
        $perPage = (int) config('sql-cache-admin-log.per_page', 15);
        $page = (int) $request->input('page', 1);

        return view('admin.db-log.index', [
            'paginator' => $storage->paginate($perPage, $page),
        ]);
    }

    public function show(string $traceId, SqlCacheLogStorage $storage): View
    {
        $context = $storage->findByTraceId($traceId);

        if (! $context) {
            abort(404);
        }

        return view('admin.db-log.show', ['context' => $context]);
    }

    /**
     * FONTOS: a DB- és a Cache-napló (lásd AdminCacheLogController) UGYANAZT
     * a SqlCacheLogStorage-t osztja (fájlonként egy SqlCacheRequestLogContext,
     * ami a lekérdezéseket és a cache-műveleteket is hordozza) - ez a törlés
     * emiatt a Cache-naplót is kiüríti, nem csak a DB-lekérdezéseket. Az
     * admin.db-log.index "Összes törlése" gombjának megerősítő szövege ezt
     * jelzi is a felhasználónak.
     */
    public function clear(SqlCacheLogStorage $storage): RedirectResponse
    {
        $deleted = $storage->clear();
        AdminActionAudit::logCleared('db-log', ['db' => $deleted]);

        return redirect()->route('admin.db-log.index')
            ->with('success', __('sql-cache-admin-log.cleared', ['count' => $deleted]));
    }
}
