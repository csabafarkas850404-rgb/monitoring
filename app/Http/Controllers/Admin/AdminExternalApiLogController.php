<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminActionAudit;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * A Stripe/Billingo API-forgalom naplója (DynamoDB, lásd
 * App\Support\ExternalApiLog\ExternalApiLogStorage). A
 * jogosultságot a route-csoport middleware-je adja (routes/web.php,
 * admin.permission:billing - Superadmin ÉS BillingAdmin éri el, mert ez
 * fizetési/számlázási adatot is tartalmaz), ezért itt SZÁNDÉKOSAN nincs
 * saját konstruktor-middleware (lásd AdminRefundController ugyanezt a
 * mintát).
 */
class AdminExternalApiLogController extends Controller
{
    public function index(Request $request, ExternalApiLogStorage $storage): View
    {
        $cursor = $request->query('cursor');
        $cursor = is_string($cursor) ? $cursor : null;

        $page = $storage->paginate((int) config('external-api-log.per_page', 15), $cursor);

        return view('admin.external-api-log.index', [
            'summaries' => $page['items'],
            'nextCursor' => $page['nextCursor'],
            'isFirstPage' => $cursor === null,
            'retentionDays' => (int) config('external-api-log.retention_days', 7),
        ]);
    }

    public function show(string $traceId, ExternalApiLogStorage $storage): View
    {
        $context = $storage->findByTraceId($traceId);

        if (! $context) {
            abort(404);
        }

        return view('admin.external-api-log.show', ['context' => $context]);
    }

    public function clear(ExternalApiLogStorage $storage): RedirectResponse
    {
        $deleted = $storage->clear();
        AdminActionAudit::logCleared('external-api-log', ['dynamodb' => $deleted]);

        return redirect()->route('admin.external-api-log.index')
            ->with('success', __('admin.external_api_log.cleared', ['count' => $deleted]));
    }
}
