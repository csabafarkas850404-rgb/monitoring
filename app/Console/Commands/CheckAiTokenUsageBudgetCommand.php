<?php

namespace App\Console\Commands;

use App\Mail\AiTokenUsageAlert;
use App\Services\AiTokenUsageService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Naponta ellenőrzi a jelenlegi hónap AI (Claude) token-felhasználását a
 * config/ai-usage.php-ban beállított havi kerethez (App\Services\
 * ClaudeClient::recordUsage() által naplózott App\Models\AiTokenUsageLog
 * sorok összesítve, lásd App\Services\AiTokenUsageService) - ha a
 * felhasználás eléri az 'alert_threshold_percent' küszöböt, emailt küld
 * (App\Mail\AiTokenUsageAlert) a MAIL_ERROR_ADDRESSES címzetteknek.
 *
 * Havonta LEGFELJEBB EGYSZER riaszt - egy cache-flag (lásd $cacheKey)
 * jelzi, hogy ebben a hónapban már ment riasztás, hogy ne kapjon az admin
 * minden nap egy újabb emailt, amíg a keret nem nullázódik a hónap
 * váltásával. A flag a hónap végén jár le (Cache::put ... $month->endOfMonth()),
 * így a következő hónapban automatikusan újra riaszthat.
 */
class CheckAiTokenUsageBudgetCommand extends Command
{
    protected $signature = 'ai-usage:check-budget';

    protected $description = 'Riaszt emailben, ha a jelenlegi hónap AI token-felhasználása eléri a beállított havi keret-küszöböt.';

    public function handle(AiTokenUsageService $usage): int
    {
        $month = CarbonImmutable::now();
        $usedPercent = $usage->usedPercentForMonth($month);
        $threshold = $usage->alertThresholdPercent();

        if ($usedPercent < $threshold) {
            $this->info("Havi AI token-felhasználás {$usedPercent}% - a {$threshold}%-os küszöb alatt, nincs teendő.");

            return self::SUCCESS;
        }

        $cacheKey = 'ai_usage_alert_sent:'.$month->format('Y-m');

        if (Cache::has($cacheKey)) {
            $this->comment('A küszöb már elérve, de ebben a hónapban már ment riasztás - nem küldök újra.');

            return self::SUCCESS;
        }

        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->warn("Havi AI token-felhasználás {$usedPercent}% (küszöb: {$threshold}%), de nincs beállítva MAIL_ERROR_ADDRESSES - nem küldtem riasztást, csak ez a kimenet jelzi.");

            return self::SUCCESS;
        }

        Mail::to($recipients)->send(new AiTokenUsageAlert(
            usedTokens: $usage->totalTokensForMonth($month),
            budget: $usage->monthlyBudget(),
            usedPercent: $usedPercent,
            thresholdPercent: $threshold,
        ));

        Cache::put($cacheKey, true, $month->endOfMonth());

        $this->info("Riasztás elküldve ({$usedPercent}% felhasználva): ".implode(', ', $recipients));

        return self::SUCCESS;
    }
}
