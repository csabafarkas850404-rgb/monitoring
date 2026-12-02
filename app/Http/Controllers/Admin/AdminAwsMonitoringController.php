<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\AskAwsInfraAdvisorRequest;
use App\Services\AwsInfraAdvisorService;
use App\Services\AwsMonitoringService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Az éles AWS infrastruktúra monitorozó oldala: élő CloudWatch metrikák
 * (App\Services\AwsMonitoringService), szervertípusonkénti üzemeltetési
 * útmutató (lang/{hu,en}/aws-monitoring.php) és AI tanácsadó (App\
 * Services\AwsInfraAdvisorService) - lásd config/aws-monitoring.php.
 */
class AdminAwsMonitoringController extends Controller
{
    public function index(AwsMonitoringService $monitoring, AwsInfraAdvisorService $advisor): View
    {
        return view('admin.aws-monitoring.index', [
            'snapshot' => $monitoring->snapshot(),
            'advisorEnabled' => $advisor->isConfigured(),
        ]);
    }

    public function refresh(AwsMonitoringService $monitoring): RedirectResponse
    {
        $monitoring->forgetSnapshot();

        return redirect()->route('admin.aws-monitoring.index');
    }

    public function ask(AskAwsInfraAdvisorRequest $request, AwsInfraAdvisorService $advisor): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            // null = az AI nincs konfigurálva vagy hibázott - a kliens ilyenkor
            // hibaüzenetet mutat (lásd resources/js/admin-aws-advisor.js).
            'reply' => $advisor->ask($validated['message'], $validated['history'] ?? []),
        ]);
    }
}
