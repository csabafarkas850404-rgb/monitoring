<?php

namespace App\Services;

use App\Contracts\ErrorRepository;
use App\Models\ReportedError;
use App\Support\ErrorReporting\SensitiveDataMasker;
use App\Support\ErrorReporting\TextSanitizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Jelzi a booker-commands repo GitHub Actions workflow-jának
 * (repository_dispatch), hogy egy rögzített (reported_errors) OPEN hibához
 * Claude Code-dal készítsen javítást és nyisson PR-t a hiba forrás-repójának
 * (reported_errors.source - "monitoring" vagy "booker-node") main branch-ére -
 * lásd App\Console\Commands\DispatchOpenErrorsCommand és
 * booker-commands/.github/workflows/auto-fix-reported-error*.yml.
 * A booker-node a saját, belső hibáit a
 * App\Http\Controllers\Internal\ExternalErrorReportController végponton
 * jelenti be - onnantól ugyanezen a láncon megy tovább.
 *
 * A "dispatchelt" állapotot a reported_errors.claude_dispatched_at oszlop
 * jelzi (nem a status-t) - a hiba a felhasználók/admin felé továbbra is
 * OPEN marad addig, amíg valaki (a PR review-ja után) ténylegesen
 * fel nem oldja (markAsResolved), csak a duplikált dispatch ellen véd.
 *
 * A küldést három fék korlátozza (config/services.php github_dispatch):
 * a sikertelen próbálkozások száma (max_attempts - utána a hiba kimarad, és nem
 * állítja meg a többit), a napi felső korlát (daily_limit) és a kizáró lista
 * (átmeneti hibák osztály és üzenet szerint). A GitHubra kerülő üzenet és hívási
 * lánc maszkolt és méretkorlátos (lásd SensitiveDataMasker).
 */
readonly class ErrorDispatchService
{
    public function __construct(private ErrorRepository $errors) {}

    public function isConfigured(): bool
    {
        return filled(config('services.github_dispatch.token'));
    }

    /**
     * @return Collection<int, ReportedError> a ténylegesen dispatchelt hibák
     */
    public function dispatchOpenErrors(): Collection
    {
        $batchSize = (int) config('services.github_dispatch.batch_size', 3);
        $dailyLimit = (int) config('services.github_dispatch.daily_limit', 0);

        // Napi felső korlát: az elmúlt 24 órában elküldöttek után maradt keret a batch felső határa.
        if ($dailyLimit > 0) {
            $batchSize = min($batchSize, $dailyLimit - $this->errors->countDispatchedSince(now()->subDay()));
        }

        if ($batchSize <= 0) {
            return new Collection;
        }

        return $this->errors->getOpenUndispatched(
            $batchSize,
            config('services.github_dispatch.exclude_exception_classes', []),
            (int) config('services.github_dispatch.redispatch_cooldown_hours', 0),
            (int) config('services.github_dispatch.max_attempts', 0),
            config('services.github_dispatch.exclude_message_patterns', []),
        )
            ->filter(fn (ReportedError $error) => $this->dispatch($error))
            ->values();
    }

    /**
     * A hiba forrása (reported_errors.source) dönti el, melyik
     * booker-commands workflow-t kell aktiválni - a monitoring hibái a
     * monitoring repót, a booker-node hibái a booker-node repót checkoutolják
     * (lásd booker-commands/.github/workflows/auto-fix-reported-error*.yml).
     * Ismeretlen source-nál a monitoring ág az alapértelmezett (visszafelé
     * kompatibilis a source oszlop bevezetése előtti sorokkal).
     */
    private function eventTypeFor(ReportedError $error): string
    {
        return match ($error->source) {
            'booker-node' => config('services.github_dispatch.event_type_node'),
            default => config('services.github_dispatch.event_type'),
        };
    }

    private function dispatch(ReportedError $error): bool
    {
        try {
            $response = Http::withToken(config('services.github_dispatch.token'))
                ->acceptJson()
                ->timeout(10)
                ->connectTimeout(5)
                ->post(sprintf(
                    'https://api.github.com/repos/%s/%s/dispatches',
                    config('services.github_dispatch.owner'),
                    config('services.github_dispatch.repo'),
                ), [
                    'event_type' => $this->eventTypeFor($error),
                    'client_payload' => [
                        'id' => $error->id,
                        'signature' => $error->signature,
                        'route_name' => $error->route_name,
                        'trace_id' => $error->trace_id,
                        'exception_class' => $error->exception_class,
                        // Személyes adat (beírt SQL-értékek, e-mail, token) nélkül és méretkorláttal - a
                        // GitHub a csomag méretét korlátozza (422), a naplók és Claude pedig kívül vannak.
                        'message' => SensitiveDataMasker::mask((string) $error->message, (int) config('services.github_dispatch.message_max_chars', 1500)),
                        'file' => $error->file,
                        'line' => $error->line,
                        'stack_trace' => SensitiveDataMasker::mask((string) $error->stack_trace, (int) config('services.github_dispatch.stack_trace_max_chars', 3000)),
                    ],
                ]);
        } catch (ConnectionException $e) {
            // Időtúllépés / elérhetetlen GitHub: nem állíthatja meg a batch többi hibáját.
            Log::warning('GitHub repository_dispatch nem érhető el a reported_errors bejegyzéshez', [
                'reported_error_id' => $error->id,
                'error' => TextSanitizer::clean($e->getMessage(), 500),
            ]);

            $this->errors->markDispatchFailed($error->id);

            return false;
        }

        if ($response->failed()) {
            Log::warning('GitHub repository_dispatch sikertelen a reported_errors bejegyzéshez', [
                'reported_error_id' => $error->id,
                'status' => $response->status(),
                'body' => TextSanitizer::clean($response->body(), 2000),
            ]);

            // Sikertelen küldés: a számláló miatt a tartósan hibás hiba egy idő után kimarad.
            $this->errors->markDispatchFailed($error->id);

            return false;
        }

        $this->errors->markDispatched($error->id);

        return true;
    }
}
