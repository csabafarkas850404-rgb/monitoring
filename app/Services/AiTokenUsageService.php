<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use App\Models\AiTokenUsageLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Összesítő lekérdezések az App\Models\AiTokenUsageLog táblára - az admin
 * "AI token használat" felülethez (App\Http\Controllers\Admin\
 * AdminAiUsageController) és a havi keret-riasztáshoz
 * (App\Console\Commands\CheckAiTokenUsageBudgetCommand). Lásd
 * config/ai-usage.php a keret/küszöb beállításokról.
 */
class AiTokenUsageService
{
    public function monthlyBudget(): int
    {
        return (int) config('ai-usage.monthly_token_budget');
    }

    public function alertThresholdPercent(): int
    {
        return (int) config('ai-usage.alert_threshold_percent');
    }

    public function totalTokensForMonth(CarbonImmutable $month): int
    {
        return (int) AiTokenUsageLog::query()
            ->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->sum('total_tokens');
    }

    /**
     * @return Collection<string, array{feature: AiUsageFeature, input_tokens: int, output_tokens: int, total_tokens: int}>
     */
    public function byFeatureForMonth(CarbonImmutable $month): Collection
    {
        return AiTokenUsageLog::query()
            ->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->selectRaw('feature, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens, SUM(total_tokens) as total_tokens')
            ->groupBy('feature')
            ->get()
            ->keyBy(fn (AiTokenUsageLog $row) => $row->feature->value)
            ->map(fn (AiTokenUsageLog $row) => [
                'feature' => $row->feature,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'total_tokens' => (int) $row->total_tokens,
            ]);
    }

    /**
     * Az utolsó $months hónap (a jelenlegit is beleértve) összesített
     * token-száma, a legrégebbitől a legfrissebbig sorban - a "Havi
     * alakulás" táblázathoz.
     *
     * @return Collection<int, array{month: CarbonImmutable, total_tokens: int}>
     */
    public function recentMonths(int $months = 6): Collection
    {
        $now = CarbonImmutable::now();

        return collect(range($months - 1, 0))
            ->map(function (int $offset) use ($now) {
                $month = $now->subMonthsNoOverflow($offset);

                return [
                    'month' => $month,
                    'total_tokens' => $this->totalTokensForMonth($month),
                ];
            })
            ->values();
    }

    public function usedPercentForMonth(CarbonImmutable $month): float
    {
        $budget = $this->monthlyBudget();

        if ($budget <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->totalTokensForMonth($month) / $budget) * 100, 1));
    }
}
