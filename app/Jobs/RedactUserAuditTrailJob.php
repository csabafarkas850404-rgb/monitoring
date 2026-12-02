<?php

namespace App\Jobs;

use App\Models\DynamoAuditLog;
use App\Services\AuditLogService;
use App\Services\UserAuditTrailService;
use App\Support\AuditRedaction;
use App\Support\DynamoBatchDelete;
use App\Support\JobBackoff;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * GDPR 17. cikk (törléshez való jog) kiegészítése - lásd
 * AccountDeletionService::deleteAccount(). A `HasQueuedAudits` trait az
 * old_values/new_values-ban SOSEM takarja ki az általános PII-t (név,
 * email) - lásd App\Support\AuditRedaction docblockja, szándékosan csak
 * hitelesítő adatokat takar ki írás közben -, tehát egy fiók anonimizálása
 * után a neve/email címe VÁLTOZATLANUL megmaradna a korábbi audit-
 * bejegyzésekben (DynamoDB, 30 napos TTL-ig). Ez a job utólag, célzottan
 * ezeket a mezőket (lásd AuditRedaction::redactPersonalData()) takarja ki
 * minden, a userhez tartozó audit-bejegyzésben. Az email címmel / a
 * telefonszám hash-ével kulcsolt AuthEvent bejegyzéseket (zárolás, SMS-kód)
 * törli, mert ott maga a kulcs a személyes adat.
 *
 * Az (típus => ID-k) térképet AccountDeletionService::deleteAccount() ELEJÉN,
 * MÉG a tényleges törlés/anonimizálás ELŐTT kell feloldani (lásd
 * UserAuditTrailService::resolveAllIds()) és ide, konstruktor-paraméterként
 * átadni - nem itt, a jobon belül újra feloldani -, mert a
 * deleteAccount() időközben ténylegesen töröl social fiókokat, amik utána
 * relációval már nem lennének megtalálhatók.
 *
 * SZÁNDÉKOSAN nem terjed ki az S3-archívumra (lásd
 * FlushAuditLogsToS3Command) - egy JSON Lines fájlban soronkénti utólagos
 * redakció nem praktikus egyetlen UpdateItem-mel; az archívum védelme a
 * megőrzési idő korlátozásán (lásd PruneAuditLogsS3Command) múlik, nem
 * egyedi rekord-szintű törlésen.
 */
class RedactUserAuditTrailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  array<string, array<int, int|string>>  $idsByType  lásd UserAuditTrailService::resolveAllIds()
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $idsByType,
    ) {}

    /**
     * Ritka (fiók-törléskor egyszer futó), jogilag fontos (GDPR 17. cikk)
     * művelet - lásd App\Jobs\DeleteUserDynamoDataJob ugyanezt az
     * indoklást a hosszabb backoff-ablakra.
     */
    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(AuditLogService $auditLogService): void
    {
        foreach ($this->idsByType as $type => $ids) {
            if ($type === UserAuditTrailService::AUTH_EVENT_TYPE) {
                // Az AuthEvent bejegyzések kulcsa maga az email cím / a
                // telefonszám hash-e (lásd UserAuditTrailService::resolveIds())
                // - a kulcsot nem lehet kitakarni, ezért ezek törlődnek.
                foreach ($ids as $id) {
                    DynamoBatchDelete::models($auditLogService->historyFor($type, $id));
                }

                continue;
            }

            foreach ($ids as $id) {
                $auditLogService->historyFor($type, $id)->each(function (DynamoAuditLog $entry): void {
                    $oldValues = AuditRedaction::redactPersonalData($entry->old_values ?? []);
                    $newValues = AuditRedaction::redactPersonalData($entry->new_values ?? []);

                    if ($oldValues !== ($entry->old_values ?? []) || $newValues !== ($entry->new_values ?? [])) {
                        $entry->update(['old_values' => $oldValues, 'new_values' => $newValues]);
                    }
                });
            }
        }
    }
}
