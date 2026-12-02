<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Services\SupportTicketTranslator;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Egy nem magyar nyelvű SupportTicket leírásának magyarra fordítása az
 * admin felülethez - lásd App\Jobs\TriageUserReportJob mintáját.
 *
 * Dispatch: App\Http\Controllers\Admin\AdminSupportTicketController::translate()
 * - SZÁNDÉKOSAN gombnyomásra (a ticket admin show oldalán "Fordítás
 * magyarra" gomb), NEM automatikusan a ticket beküldésekor (lásd
 * App\Http\Controllers\SupportReportController::store() docblockja), hogy
 * egy beállított API kulcs mellett se AI-hívás induljon minden egyes nem
 * magyar ticketnél admin-döntés nélkül. Szinkron dispatchSync()-cel hívva
 * fut, hogy az admin azonnal lássa az eredményt a redirect után.
 *
 * Ha nincs ANTHROPIC_API_KEY beállítva, vagy a hívás hibázik, csendben no-op
 * marad (translated_body null marad, az admin az eredeti szöveget látja) -
 * a ticket kezelése sosem függhet az AI elérhetőségétől.
 */
class TranslateSupportTicketJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public SupportTicket $ticket)
    {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function handle(SupportTicketTranslator $translator): void
    {
        $translated = $translator->translateToHungarian($this->ticket->original_body, $this->ticket->original_locale);

        if ($translated !== null) {
            $this->ticket->translated_body = $translated;
            $this->ticket->save();
        }
    }
}
