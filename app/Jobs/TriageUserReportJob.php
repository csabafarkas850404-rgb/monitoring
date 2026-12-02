<?php

namespace App\Jobs;

use App\Enums\AiUsageFeature;
use App\Enums\ReportPriority;
use App\Models\UserReport;
use App\Services\ClaudeClient;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Egy frissen létrehozott UserReport-hoz AI-priorizálást + rövid összegzést
 * készít (App\Enums\ReportPriority + egy pár mondatos indoklás), hogy az
 * admin (AdminReportController::index()) a legsürgősebb jelentéseket lássa
 * elöl, és gyorsan átlássa a kontextust anélkül, hogy minden jelentést
 * végig kellene olvasnia. SOSEM hoz döntést (dismiss/action) - kizárólag
 * sorrendezéshez/tájékoztatáshoz ad támpontot, a tényleges döntés mindig
 * egy admin kattintása.
 *
 * Dispatch: App\Http\Controllers\Admin\AdminReportController::triage() -
 * SZÁNDÉKOSAN gombnyomásra (admin.reports.show oldal "AI-elemzés indítása"
 * gombja), NEM automatikusan a jelentés létrehozásakor (lásd
 * App\Services\UserSafetyService::report() docblockja), hogy egy
 * beállított API kulcs mellett se AI-hívás induljon minden egyes
 * jelentésnél admin-döntés nélkül. Szinkron dispatchSync()-cel hívva fut
 * (az admin azonnal látja az eredményt a redirect után), a ShouldQueue
 * ettől függetlenül megmaradt, hogy a retry()-logika (2 próbálkozás)
 * konzisztens maradjon a többi jobbal.
 *
 * Ha nincs ANTHROPIC_API_KEY beállítva, vagy a hívás/parse-olás bármiért
 * hibázik, csendben no-op marad (ai_priority/ai_summary null marad) - a
 * moderációs folyamat sosem függhet az AI elérhetőségétől.
 */
class TriageUserReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public UserReport $report)
    {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function handle(ClaudeClient $claude): void
    {
        if (! $claude->isConfigured()) {
            return;
        }

        $priorReportsCount = UserReport::where('reported_user_id', $this->report->reported_user_id)
            ->where('id', '!=', $this->report->id)
            ->count();

        $system = <<<'SYSTEM'
            Egy társkereső app moderációs jelentéseit priorizálod egy admin
            csapatnak. Válaszolj KIZÁRÓLAG egy JSON objektummal, más szöveg
            nélkül, pontosan ezzel a sémával:
            {"priority": "low|medium|high|critical", "summary": "1-2 mondatos magyar összegzés"}

            Szempontok a priority-hoz:
            - critical: kiskorúra utaló jelzés, azonnali fizikai veszély, súlyos zaklatás
            - high: ismétlődő szabályszegés (ugyanaz a user már többször jelentve), erőszakos/fenyegető tartalom
            - medium: konkrét, ellenőrizhető szabályszegés, de nem sürgős
            - low: bizonytalan/vitatott, kevés infó, valószínűleg alaptalan vagy spam

            SOHA ne javasolj konkrét intézkedést (fiók felfüggesztés stb.) -
            csak a súlyosságot és egy rövid, tényszerű összegzést adj, a
            döntést mindig egy ember hozza meg.
            SYSTEM;

        $prompt = sprintf(
            "Ok: %s\nLeírás: %s\nA jelentett user ellen korábban benyújtott (elbírált vagy függő) jelentések száma: %d",
            $this->report->reason->label(),
            $this->report->description ?: '(nincs megadva)',
            $priorReportsCount,
        );

        try {
            $raw = $claude->complete($system, $prompt, 300, AiUsageFeature::ReportTriage);
            $data = json_decode($this->extractJson($raw), true, flags: JSON_THROW_ON_ERROR);

            $priority = ReportPriority::tryFrom($data['priority'] ?? '');
            $summary = is_string($data['summary'] ?? null) ? Str::limit($data['summary'], 500) : null;

            if (! $priority || ! $summary) {
                throw new \RuntimeException('Váratlan Claude válasz formátum.');
            }

            $this->report->ai_priority = $priority;
            $this->report->ai_summary = $summary;
            $this->report->save();
        } catch (Throwable $e) {
            Log::warning('UserReport AI triázs sikertelen', [
                'report_id' => $this->report->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * A modell néha ```json``` code fence-be csomagolja a választ a
     * kifejezett "csak JSON-t" kérés ellenére is - ezt tisztítja le.
     */
    private function extractJson(string $raw): string
    {
        $trimmed = trim($raw);

        if (preg_match('/\{.*\}/s', $trimmed, $matches)) {
            return $matches[0];
        }

        return $trimmed;
    }
}
