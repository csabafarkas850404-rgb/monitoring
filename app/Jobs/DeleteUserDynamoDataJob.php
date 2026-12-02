<?php

namespace App\Jobs;

use App\Models\DynamoFcmToken;
use App\Models\DynamoMessage;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Services\MatchesService;
use App\Support\DynamoBatchDelete;
use App\Support\JobBackoff;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Egy törölt fiók DynamoDB-ben tárolt személyes adatainak (chat üzenetek,
 * matchek, lájkok, értesítések, push-tokenek) végleges eltávolítása - lásd AccountDeletionService::deleteAccount().
 *
 * Külön (queued) job, mert egy aktív usernek akár több tucat/száz match-e és
 * üzenete is lehet - ezt nem szinkron, a fiók-törlés HTTP requestjén belül
 * futtatjuk, hanem a háttérben, ugyanúgy, ahogy pl. az ArchiveInvoicePdfJob
 * sem blokkolja a hívó folyamatot.
 *
 * Amit ez a job SZÁNDÉKOSAN nem töröl: a DynamoPaymentRecord (fizetési
 * napló) bejegyzéseket - ezek a billing_accounts/invoices MySQL sorokhoz
 * hasonlóan számviteli/jogi megőrzési kötelezettség alá eshetnek (GDPR 17.
 * cikk (3) bekezdés b) pontja szerinti kivétel), ezért az "elfeledtetéshez
 * való jog" ezekre nem terjed ki.
 */
class DeleteUserDynamoDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(
        public readonly int $userId,
    ) {}

    /**
     * Ritka (fiók-törléskor egyszer futó), jogilag fontos (GDPR 17. cikk)
     * művelet - a hosszabb backoff-ablak (10s...6óra) ugyanazt a mintát
     * követi, mint App\Jobs\CreateInvoiceJob: a queue worker konténer
     * folyamatosan fut, tehát megéri több esélyt adni a sikeres törlésre,
     * mielőtt kézi beavatkozás kellene.
     */
    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(MatchesService $matchesService): void
    {
        $matches = $matchesService->getMatchesForUser($this->userId);

        foreach ($matches as $match) {
            // Cross-region matchnél a MÁSIK fél régiójában lévő másolatot is
            // (GDPR 17. cikk mindkettőt érinti) - lásd deleteConversation().
            DynamoMessage::deleteConversation($match);

            // A match másik oldala (a másik user user_id/matched_user_id
            // párja) - enélkül a másik fél match-listájában egy "szellem"
            // (törölt userre mutató) match maradna.
            DynamoUserMatch::find(['user_id' => $match->matched_user_id, 'matched_user_id' => $this->userId])?->delete();

            $match->delete();

            DynamoUserMatch::forgetMatchedUserIds((int) $match->matched_user_id);
        }

        DynamoUserMatch::forgetMatchedUserIds($this->userId);

        // A user által leadott lájkok; a felé érkezettek nem törölhetők kulcs
        // szerint (nincs GSI), azok a TTL-lel lejárnak (config('likes.ttl_days')).
        DynamoUserLike::deleteAllFrom($this->userId);

        // A user értesítései (a tartalmuk, pl. egy match neve, személyes adat) és a push-tokenjei
        // (az eszközhöz kötött azonosító) - a fióktörlés nem a User::deleted() hookon át fut
        // (a sort anonimizáljuk, nem delete()-eljük), ezért itt kell őket eltávolítani.
        DynamoUserNotification::deleteAllFor($this->userId);

        DynamoBatchDelete::models(
            DynamoFcmToken::where('user_id', $this->userId)
                ->withIndex('user_id-index')
                ->get()
        );
    }
}
