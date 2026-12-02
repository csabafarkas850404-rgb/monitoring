<?php

namespace App\Services;

use App\Enums\AiUsageFeature;
use App\Models\UserReportAppeal;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin-válasz draft egy fellebbezéshez (App\Http\Controllers\Admin\
 * AdminReportController::draftAppealResponse()) - az admin mindig átnézi/
 * szerkeszti a form textarea-jában, mielőtt ténylegesen elküldi
 * (approveAppeal()/denyAppeal(), ami az App\Notifications\
 * AppealDecisionNotification-t küldi ki). Ez a service SOSEM ér el
 * felhasználót közvetlenül.
 */
class AppealResponseDrafter
{
    public function __construct(private readonly ClaudeClient $claude) {}

    /**
     * @return string|null null, ha az AI nincs konfigurálva, vagy a hívás
     *                     hibázott - a hívó ilyenkor hibaüzenetet mutat, az
     *                     admin kézzel írja meg a választ.
     */
    public function draft(UserReportAppeal $appeal, bool $approving): ?string
    {
        if (! $this->claude->isConfigured()) {
            return null;
        }

        $system = <<<'SYSTEM'
            Egy társkereső app admin csapatának segítesz megírni egy
            udvarias, tömör (2-4 mondatos) magyar nyelvű választ egy
            felhasználó fiók-felfüggesztés elleni fellebbezésére. A választ
            KÖZVETLENÜL a felhasználó fogja olvasni. Ne magyarázd túl, ne
            legyél robotikus, ne ígérj olyat, amit a döntés nem támaszt alá.
            Csak magát a válaszszöveget add vissza, semmi mást (nincs
            bevezető, nincs "Íme a válasz:" jellegű keret).
            SYSTEM;

        $decision = $approving
            ? 'A döntés: a fellebbezés ELFOGADVA, a fiók felfüggesztése FELOLDVA. A válasz legyen barátságos, üdvözölje vissza, és jelezze röviden, hogy mire figyeljen a jövőben.'
            : 'A döntés: a fellebbezés ELUTASÍTVA, a felfüggesztés MARAD. A válasz legyen tárgyilagos, empatikus, de egyértelmű - ne hagyjon teret félreértésre, hogy a döntés végleges (hacsak nincs újabb fellebbezési lehetőség).';

        $prompt = sprintf(
            "%s\n\nA jelentés oka: %s\nA fellebbezés szövege a felhasználótól: %s",
            $decision,
            $appeal->report?->reason?->label() ?? '(nincs adat)',
            $appeal->message,
        );

        try {
            $draft = trim($this->claude->complete($system, $prompt, 400, AiUsageFeature::AppealDraft));

            return $draft !== '' ? Str::limit($draft, 2000, '') : null;
        } catch (Throwable $e) {
            Log::warning('Appeal AI draft generálás sikertelen', [
                'appeal_id' => $appeal->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * A form textarea JELENLEGI szövegét (lehet a draft() eredménye, lehet
     * az admin által már átírt szöveg) fordítja le a megadott locale-ra -
     * pl. mielőtt a felhasználó saját nyelvén küldenék ki
     * (App\Notifications\AppealDecisionNotification). Az admin a fordítást
     * IS átnézi/szerkeszti tovább küldés előtt, ugyanabban a textarea-ban.
     *
     * @return string|null null, ha az AI nincs konfigurálva, a szöveg üres,
     *                     vagy a hívás hibázott.
     */
    public function translate(string $text, string $targetLocale): ?string
    {
        if (! $this->claude->isConfigured() || trim($text) === '') {
            return null;
        }

        $language = $this->languageName($targetLocale);

        $system = <<<SYSTEM
            Egy társkereső app admin válaszát fordítod le {$language} nyelvre
            a felhasználó számára. A jelentés/hangnem maradjon udvarias és
            tömör, a tartalmi jelentés NE változzon. Csak magát a lefordított
            szöveget add vissza, semmi mást (nincs bevezető, nincs
            magyarázat, nincs idézőjel).
            SYSTEM;

        try {
            $translated = trim($this->claude->complete($system, $text, 400, AiUsageFeature::AppealTranslate));

            return $translated !== '' ? Str::limit($translated, 2000, '') : null;
        } catch (Throwable $e) {
            Log::warning('Appeal-válasz fordítás sikertelen', [
                'target_locale' => $targetLocale,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function languageName(string $locale): string
    {
        return match ($locale) {
            'hu' => 'magyar',
            'en' => 'angol',
            default => $locale,
        };
    }
}
