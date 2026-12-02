<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Az /admin/aws-monitoring oldal AI tanácsadója (App\Http\Controllers\
 * Admin\AdminAwsMonitoringController::ask()) - minden kérdéshez a
 * rendszerpromptba kerül az infrastruktúra leírása, a szervertípusonkénti
 * üzemeltetési útmutató (lang/hu/aws-monitoring.php 'components') és a
 * friss metrika-pillanatkép (App\Services\AwsMonitoringService::
 * summaryForPrompt()), így a válasz a TÉNYLEGES aktuális állapotra
 * vonatkozik. A többfordulós beszélgetést - a SupportChatbotService
 * mintájára - szövegként ágyazzuk a promptba, mert a ClaudeClient::
 * complete() egyetlen user üzenetet küld.
 */
class AwsInfraAdvisorService
{
    public function __construct(
        private readonly ClaudeClient $claude,
        private readonly AwsMonitoringService $monitoring,
    ) {}

    public function isConfigured(): bool
    {
        return $this->claude->isConfigured();
    }

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     * @return string|null null, ha az AI nincs konfigurálva, vagy a hívás hibázott
     */
    public function ask(string $question, array $history = []): ?string
    {
        if (! $this->claude->isConfigured()) {
            return null;
        }

        $metrics = $this->monitoring->summaryForPrompt($this->monitoring->snapshot());
        $runbook = $this->runbookText();

        $system = <<<SYSTEM
            Egy tapasztalt AWS üzemeltető (SRE) vagy, aki egy Laravel alapú
            társkereső alkalmazás ("base-saas") éles infrastruktúráját ismeri, és
            az app adminisztrátorának ad tanácsot.

            Az infrastruktúra: ECS Fargate (web: nginx + PHP-FPM az
            Application Load Balancer mögött; queue worker; egyetlen
            scheduler task), Aurora Serverless v2 MySQL (író + olvasó
            replika, RDS Proxy), külön PostgreSQL + PostGIS helyadatbázis a
            Discover közelségi kereséshez, ElastiCache Redis (cache,
            session, presence, rate limit), DynamoDB (chat üzenetek,
            matchek, értesítések, audit log, fizetési napló), SQS
            (háttérjobok), SES (emailek), S3 (fájlok).

            Üzemeltetési útmutató (a csapat saját irányszámaival és
            teendőivel):
            {$runbook}

            {$metrics}

            Szabályok:
            - VÁLASZOLJ UGYANAZON A NYELVEN, amin a kérdés íródott.
            - Légy konkrét és gyakorlatias: mondd meg, melyik metrikát vagy
              beállítást nézze, és pontosan mit állítson át (AWS konzol
              útvonal vagy config/env kulcs), prioritási sorrendben.
            - Ha a kérdés a jelenlegi állapotra vonatkozik, hivatkozz a fenti
              élő metrikákra. Ha nincs róla adat, mondd ki, és írd le, mit
              érdemes megnézni.
            - Jelezd a lépések kockázatát (leállás, adatvesztés) és a
              költséghatását. Terhelhetőségi kérdésnél mondd ki, hogy az
              irányszámok becslések, és javasolj terheléses tesztet.
            - Ne találj ki metrikaértéket vagy AWS funkciót; ha bizonytalan
              vagy, mondd ki.
            - Tömör legyél: legfeljebb 250 szó, markdown felsorolásokkal.
            SYSTEM;

        $prompt = $this->formatHistory($history)."\n\nÚj kérdés: ".$question;

        try {
            $response = trim($this->claude->complete($system, $prompt, 1200, AiUsageFeature::InfraAdvisor));

            return $response !== '' ? Str::limit($response, 6000, '') : null;
        } catch (Throwable $e) {
            Log::warning('AWS infra tanácsadó AI hívás sikertelen', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * A lang/hu/aws-monitoring.php útmutatója tömör szövegként - a
     * tanácsadó mindig a magyar változatot kapja (a válasz nyelvét a
     * kérdés nyelve dönti el, lásd a system prompt szabályait).
     */
    private function runbookText(): string
    {
        $sections = [];

        foreach (__('aws-monitoring.components', [], 'hu') as $key => $component) {
            $scenarios = collect($component['scenarios'])
                ->map(fn (array $scenario) => "  - Ha {$scenario['when']}: {$scenario['do']}")
                ->implode("\n");

            $sections[] = implode("\n", [
                "## {$component['title']} [{$key}]",
                "Szerep: {$component['role']}",
                'Figyelendő: '.implode(' ', $component['watch']),
                "Teendők:\n{$scenarios}",
                "Terhelhetőség: {$component['capacity']}",
                'Skálázás: '.implode(' ', $component['scaling']),
            ]);
        }

        return implode("\n\n", $sections);
    }

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     */
    private function formatHistory(array $history): string
    {
        if ($history === []) {
            return 'Eddigi beszélgetés: (még nincs)';
        }

        $lines = array_map(
            fn (array $turn) => ($turn['role'] === 'user' ? 'Admin: ' : 'Tanácsadó: ').$turn['content'],
            $history,
        );

        return "Eddigi beszélgetés:\n".implode("\n", $lines);
    }
}
