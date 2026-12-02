<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Nem magyar nyelven beküldött hibabejelentés (App\Models\SupportTicket,
 * App\Models\SupportTicketReply) magyarra fordítása az admin felülethez
 * (App\Http\Controllers\Admin\AdminSupportTicketController) - lásd
 * App\Jobs\TranslateSupportTicketJob, ami ezt hívja. Ugyanaz a forma, mint
 * App\Services\AppealResponseDrafter::translate(), csak a cél nyelv mindig
 * magyar.
 */
class SupportTicketTranslator
{
    public function __construct(private readonly ClaudeClient $claude) {}

    /**
     * @return string|null null, ha az AI nincs konfigurálva, a szöveg üres,
     *                     vagy a hívás hibázott - a hívó ilyenkor a
     *                     translated_body mezőt üresen hagyja, az admin az
     *                     eredeti szöveget látja.
     */
    public function translateToHungarian(string $text, string $sourceLocale): ?string
    {
        if (! $this->claude->isConfigured() || trim($text) === '') {
            return null;
        }

        if ($sourceLocale === 'hu') {
            return null;
        }

        $system = <<<'SYSTEM'
            Egy társkereső app admin csapatának fordítasz le egy
            felhasználói hibabejelentést/kérdést magyar nyelvre, hogy az
            admin megértse. A tartalmi jelentés NE változzon, a hangnem
            maradjon semleges. Csak magát a lefordított szöveget add
            vissza, semmi mást (nincs bevezető, nincs magyarázat, nincs
            idézőjel).
            SYSTEM;

        try {
            $translated = trim($this->claude->complete($system, $text, 800, AiUsageFeature::TicketTranslate));

            return $translated !== '' ? Str::limit($translated, 4000, '') : null;
        } catch (Throwable $e) {
            Log::warning('Support ticket fordítás sikertelen', [
                'source_locale' => $sourceLocale,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
