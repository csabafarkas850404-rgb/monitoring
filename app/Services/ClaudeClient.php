<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use App\Models\AiTokenUsageLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vékony wrapper az Anthropic Messages API-hoz - futásidőben, közvetlenül a
 * monitoring appból hívott AI-funkciókhoz (support chatbot, moderációs jelentés
 * triázs, admin-válasz draft/fordítás, support ticket fordítás,
 * üzemeltetési összefoglaló, AWS infrastruktúra tanácsadó - lásd
 * App\Enums\AiUsageFeature és /admin/docs/ai-integrations). Lásd
 * config/services.php "anthropic" szakaszát a github_dispatch-hoz (Claude
 * Code / GitHub Actions) képesti különbségért - az EGY TELJESEN KÜLÖN API
 * kulcs (a booker-commands repo GitHub Actions secretje), tehát egy itt
 * bekövetkező hitel-kimerülés/kulcs-hiba a Claude auto-fix pipeline-t nem
 * érinti, és fordítva.
 */
class ClaudeClient
{
    /**
     * Cache-kulcs, ami alatt egy NEM magától helyreálló hibát (lásd
     * rememberIfHardFailure()) jelzünk egy ideig - amíg ez a kulcs létezik,
     * isConfigured() úgy viselkedik, MINTHA nem is lenne beállítva API
     * kulcs. Ez azt jelenti, hogy pl. a support chatbot (App\Services\
     * SupportChatbotService::isConfigured() -> App\Http\Controllers\
     * SupportReportController::index() "aiEnabled") a chat-doboz
     * MEGJELENÍTÉSE előtt is már "nincs AI" állapotot lát egy korábbi
     * kudarc után, nem csak az első üzenetküldéskor derül ki csendben -
     * innentől nem próbálkozik újra minden egyes hívóval (chatbot, jelentés-
     * triázs, admin-draft/fordítás, ops digest) egy olyan hívással, amiről
     * tudjuk, hogy úgyis elhasalna.
     */
    private const string HARD_FAILURE_CACHE_KEY = 'claude_client:hard_failure';

    public function isConfigured(): bool
    {
        if (! filled(config('services.anthropic.api_key'))) {
            return false;
        }

        return ! Cache::has(self::HARD_FAILURE_CACHE_KEY);
    }

    /**
     * Egy Claude hívás, ami sima szöveget ad vissza. A hívó felelőssége
     * eldönteni, hogy prózát vár (pl. email-összefoglaló), vagy egy JSON
     * objektumot kér a system prompt-ban (ilyenkor a hívó parse-olja,
     * hibatűrően - lásd App\Jobs\TriageUserReportJob).
     *
     * $feature azonosítja a hívót a token-használati naplóban (lásd
     * recordUsage() / App\Models\AiTokenUsageLog) - MINDEN hívó köteles
     * megadni egy App\Enums\AiUsageFeature esetet, hogy az admin "AI token
     * használat" felületén (App\Http\Controllers\Admin\AdminAiUsageController)
     * és a havi keret-riasztásban (App\Console\Commands\
     * CheckAiTokenUsageBudgetCommand) funkciónként is látszódjon a fogyasztás.
     *
     * @throws RequestException|ConnectionException ha a hívás hibázik
     */
    public function complete(string $system, string $prompt, int $maxTokens, AiUsageFeature $feature): string
    {
        $response = Http::withHeaders([
            'x-api-key' => config('services.anthropic.api_key'),
            'anthropic-version' => '2023-06-01',
        ])
            ->timeout(30)
            ->connectTimeout(5)
            ->retry(2, 500, fn (Throwable $e) => self::isRetryable($e), throw: false)
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => config('services.anthropic.model'),
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

        if ($response->failed()) {
            Log::warning('Claude API hívás sikertelen', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            $this->rememberIfHardFailure($response);
            $response->throw();
        }

        $this->recordUsage($response, $feature);

        return (string) $response->json('content.0.text', '');
    }

    /**
     * Csak átmeneti hibára érdemes újrapróbálni: hálózati/timeout hiba,
     * rate limit (429) vagy szerveroldali hiba (5xx, pl. 529 overloaded). Egy
     * 4xx (hibás kérés, érvénytelen kulcs, elfogyott kredit) ugyanígy
     * bukna másodszorra is - a második hívás csak időt (a szinkron support
     * chatnél egy lefoglalt PHP-FPM workert) és egy újabb kérést jelentett.
     */
    private static function isRetryable(Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            return true;
        }

        return $e instanceof RequestException
            && ($e->response->status() === 429 || $e->response->serverError());
    }

    /**
     * Best-effort token-használat naplózás - egy DB-hiba itt SOSEM
     * boríthatja fel a tényleges AI-funkciót (a hívó már megkapta a
     * választ), ezért try/catch-csel elnyelve, csak logolva.
     */
    private function recordUsage(Response $response, AiUsageFeature $feature): void
    {
        $inputTokens = (int) $response->json('usage.input_tokens', 0);
        $outputTokens = (int) $response->json('usage.output_tokens', 0);

        try {
            AiTokenUsageLog::create([
                'feature' => $feature,
                'model' => (string) config('services.anthropic.model'),
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'total_tokens' => $inputTokens + $outputTokens,
            ]);
        } catch (Throwable $e) {
            Log::warning('Claude token-használat naplózása sikertelen', [
                'feature' => $feature->value,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Egy 401 (érvénytelen/lejárt kulcs) vagy a kredit-egyenleg kimerülését
     * jelző válasz nem áll magától helyre a következő percben/órában -
     * valakinek fel kell töltenie a keretet, vagy cserélnie a kulcsot. Ezt
     * `hard_failure_cooldown_minutes`-ig (config/services.php "anthropic")
     * cache-eljük, hogy addig isConfigured() "nincs beállítva"-ként
     * viselkedjen. Rate limit (429) / átmeneti szerver hiba (5xx) /
     * kapcsolati hiba SZÁNDÉKOSAN NEM tartozik ide - azok maguktól
     * helyreállnak (a fenti retry() már kezeli az újrapróbálkozást), egy
     * ilyen hibánál továbbra is minden hívás megpróbálkozik újra.
     */
    private function rememberIfHardFailure(Response $response): void
    {
        $isAuthFailure = $response->status() === 401;
        $isOutOfCredit = str_contains(strtolower((string) $response->json('error.message')), 'credit balance');

        if (! $isAuthFailure && ! $isOutOfCredit) {
            return;
        }

        Cache::put(
            self::HARD_FAILURE_CACHE_KEY,
            true,
            now()->addMinutes((int) config('services.anthropic.hard_failure_cooldown_minutes')),
        );
    }
}
