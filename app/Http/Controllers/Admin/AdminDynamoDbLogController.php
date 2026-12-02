<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminActionAudit;
use App\Support\DynamoDbAdminLog\DynamoDbLogStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Az SQL/cache napló admin nézeteinek mintájára (lásd
 * AdminDbLogController), de a saját
 * App\Support\DynamoDbAdminLog\* naplózásra - lásd ott a docblockokat.
 */
class AdminDynamoDbLogController extends Controller
{
    public function index(Request $request, DynamoDbLogStorage $storage): View
    {
        $perPage = (int) config('dynamodb-admin-log.per_page', 15);
        $page = (int) $request->input('page', 1);

        return view('admin.dynamodb-log.index', [
            'paginator' => $storage->paginate($perPage, $page),
        ]);
    }

    public function show(string $traceId, DynamoDbLogStorage $storage): View
    {
        $context = $storage->findByTraceId($traceId);

        if (! $context) {
            abort(404);
        }

        return view('admin.dynamodb-log.show', ['context' => $context]);
    }

    public function clear(DynamoDbLogStorage $storage): RedirectResponse
    {
        $deleted = $storage->clear();
        AdminActionAudit::logCleared('dynamodb-log', ['dynamodb' => $deleted]);

        return redirect()->route('admin.dynamodb-log.index')
            ->with('success', __('admin.dynamodb_log.cleared', ['count' => $deleted]));
    }
}
