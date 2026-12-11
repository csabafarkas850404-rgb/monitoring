<?php

namespace App\Http\Controllers\Internal;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExternalErrorReportRequest;
use Illuminate\Http\JsonResponse;

/**
 * A booker-node (és bármely jövőbeli, DB nélküli testvér-szolgáltatás)
 * hívja ezt a végpontot, amikor egy váratlan hibát ("bug", nem várt üzemi
 * körülmény, pl. Redis timeout) észlel - lásd
 * booker-node/src/laravel/errorReporter.js. A meglévő hibabejelentő
 * `reported_errors` táblájába kerül, `source=booker-node`-ként, ugyanazzal
 * a signature-alapú dedup logikával, mint a monitoring saját (PHP)
 * kivételeinél (lásd App\Services\ErrorDispatchService). Nem user-facing
 * route: a `internal.secret` middleware (megosztott titok) védi.
 */
class ExternalErrorReportController extends Controller
{
    public function store(StoreExternalErrorReportRequest $request, ErrorRepository $errors): JsonResponse
    {
        $validated = $request->validated();

        $reportedError = $errors->findOrCreate(
            ErrorData::fromExternalReport($validated, source: 'booker-node')
        );

        return response()->json(['ok' => true, 'id' => $reportedError->id]);
    }
}
