<?php

namespace App\Http\Controllers\Admin;

use App\Services\AiTokenUsageService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

/**
 * Az App\Models\AiTokenUsageLog (App\Services\ClaudeClient minden sikeres
 * hívásához egy sor) havi összesítője - lásd config/ai-usage.php a
 * keret/riasztás beállításokról, App\Console\Commands\
 * CheckAiTokenUsageBudgetCommand ugyanezen adatok alapján küld emailt.
 */
class AdminAiUsageController extends Controller
{
    public function index(AiTokenUsageService $usage): View
    {
        $currentMonth = CarbonImmutable::now();

        return view('admin.ai-usage.index', [
            'budget' => $usage->monthlyBudget(),
            'thresholdPercent' => $usage->alertThresholdPercent(),
            'usedTokens' => $usage->totalTokensForMonth($currentMonth),
            'usedPercent' => $usage->usedPercentForMonth($currentMonth),
            'byFeature' => $usage->byFeatureForMonth($currentMonth),
            'recentMonths' => $usage->recentMonths(6),
        ]);
    }
}
