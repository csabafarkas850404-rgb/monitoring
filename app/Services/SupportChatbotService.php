<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use App\Models\FaqCategory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * A hibabejelentő oldal (App\Http\Controllers\SupportChatController)
 * AI-chatbotja - csak akkor jut idáig a felhasználó, ha a kiválasztott
 * kategória App\Models\FaqItem tételei közül egyik sem oldotta meg a
 * problémáját (lásd App\Http\Controllers\SupportReportController). A
 * chatbot SOSEM dönt semmiben, kizárólag segít megfogalmazni/megoldani a
 * problémát vagy - ha nem sikerül - előkészíti a tényleges ticket szövegét
 * (App\Models\SupportTicket::chat_transcript).
 *
 * A ClaudeClient::complete() egy sima system+prompt hívás, nincs beépített
 * több-fordulós history támogatása - ezért a teljes eddigi beszélgetést
 * szövegként ágyazzuk a promptba (lásd formatHistory()), a system prompt
 * mindig ugyanaz marad.
 */
class SupportChatbotService
{
    public function __construct(private readonly ClaudeClient $claude) {}

    public function isConfigured(): bool
    {
        return $this->claude->isConfigured();
    }

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     * @param  FaqCategory|null  $category  null, ha a felhasználó "Egyéb"-et választott (nincs konkrét aloldal-kontextus)
     * @return string|null null, ha az AI nincs konfigurálva, vagy a hívás hibázott
     */
    public function respond(array $history, ?FaqCategory $category, string $userMessage): ?string
    {
        if (! $this->claude->isConfigured()) {
            return null;
        }

        if ($category) {
            $topic = $category->translated('title', 'hu');
            $faqContext = $category->items()->active()->get()
                ->map(fn ($item) => sprintf('- K: %s / V: %s', $item->translated('question', 'hu'), $item->translated('answer', 'hu')))
                ->implode("\n");
            $faqContextBlock = "Ismert GYIK a témakörben (támpontnak, de a válaszod ne\n            ismételje szó szerint, ha nem releváns):\n            {$faqContext}";
        } else {
            $topic = 'Egyéb (nem sorolható be egy konkrét aloldalhoz)';
            $faqContextBlock = '';
        }

        $system = <<<SYSTEM
            Egy társkereső app súgó-chatbotja vagy. A felhasználó a(z)
            "{$topic}" témakörben jelzett problémát, miután a kapcsolódó
            GYIK-válaszok nem oldották meg azt (vagy nem volt releváns GYIK).
            A feladatod: rövid (max 3-4 mondatos), konkrét, gyakorlati
            segítség nyújtása - kérdezz vissza, ha kell, hogy pontosan
            beazonosítsd a problémát, majd javasolj konkrét megoldást.

            {$faqContextBlock}

            Szabályok:
            - VÁLASZOLJ UGYANAZON A NYELVEN, amin a felhasználó ír.
            - Ne ígérj olyat, amit nem tudsz garantálni (pl. fiók
              módosítás, visszatérítés) - ilyenkor javasold az emailes
              hibabejelentést.
            - Ne legyél robotikus, ne ismételd a kérdést.
            - Csak a válasz szövegét add vissza, semmi mást.
            SYSTEM;

        $prompt = $this->formatHistory($history)."\n\nÚj felhasználói üzenet: ".$userMessage;

        try {
            $response = trim($this->claude->complete($system, $prompt, 500, AiUsageFeature::SupportChat));

            return $response !== '' ? Str::limit($response, 2000, '') : null;
        } catch (Throwable $e) {
            Log::warning('Support chatbot AI hívás sikertelen', [
                'category' => $category?->key,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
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
            fn (array $turn) => ($turn['role'] === 'user' ? 'Felhasználó: ' : 'Asszisztens: ').$turn['content'],
            $history,
        );

        return "Eddigi beszélgetés:\n".implode("\n", $lines);
    }
}
