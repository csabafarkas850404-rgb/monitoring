<?php

namespace App\Traits;

use App\Jobs\RecordHybridAuditLogJob;
use App\Support\AuditContext;
use App\Support\AuditRedaction;
use App\Support\Queues;
use Illuminate\Database\Eloquent\Model;

/**
 * Bármelyik Eloquent modellre rátéve automatikusan auditálja a created/
 * updated/deleted eseményeket - a tényleges DynamoDB+S3 írást aszinkron
 * módon, App\Jobs\RecordHybridAuditLogJob-on keresztül végzi (lásd ott a
 * részletes indoklást).
 *
 * A Laravel a `boot<TraitName>()` konvenció alapján automatikusan meghívja
 * ezt minden olyan modellnél, ami `use HasQueuedAudits;`-et ír - a modellnek
 * magának semmi mást nem kell tennie (nem kell felülírnia booted()-et).
 */
trait HasQueuedAudits
{
    public static function bootHasQueuedAudits(): void
    {
        static::created(function (Model $model): void {
            self::queueAuditLog($model, 'created', [], self::auditableAttributes($model, $model->getAttributes()));
        });

        static::updated(function (Model $model): void {
            $ignoredKeys = method_exists($model, 'auditIgnoredAttributes') ? $model->auditIgnoredAttributes() : [];
            $changedKeys = array_diff(array_keys($model->getChanges()), [$model->getUpdatedAtColumn(), ...$ignoredKeys]);

            if ($changedKeys === []) {
                return;
            }

            $newValues = self::auditableAttributes($model, array_intersect_key($model->getAttributes(), array_flip($changedKeys)));
            $oldValues = self::auditableAttributes($model, array_intersect_key($model->getOriginal(), array_flip($changedKeys)));

            self::queueAuditLog($model, 'updated', $oldValues, $newValues);
        });

        static::deleted(function (Model $model): void {
            self::queueAuditLog($model, 'deleted', self::auditableAttributes($model, $model->getAttributes()), []);
        });
    }

    /**
     * A modell $hidden listáján szereplő (pl. password, remember_token) és
     * az általánosan érzékenynek számító kulcsnevű attribútumokat
     * placeholderre cseréli - lásd App\Support\AuditRedaction a pontos
     * indoklásért (miért ÉRTÉK-csere és nem kulcs-eldobás).
     *
     * A modell auditHashedAttributes() listáján szereplő (nagy, pl. egy
     * teljes jogi dokumentum szövege) mezők helyett csak a SHA-256 hash-ük
     * kerül a naplóba: a változás ténye látszik, de egy-egy audit-bejegyzés
     * nem lesz több tíz KB (a DynamoDB elem-korlátja 400 KB).
     */
    private static function auditableAttributes(Model $model, array $attributes): array
    {
        $hashedKeys = method_exists($model, 'auditHashedAttributes') ? $model->auditHashedAttributes() : [];

        foreach (array_intersect(array_keys($attributes), $hashedKeys) as $key) {
            $attributes[$key] = $attributes[$key] === null ? null : 'sha256:'.hash('sha256', (string) $attributes[$key]);
        }

        return AuditRedaction::redact($attributes, $model->getHidden());
    }

    /**
     * Az aktor és az IP az App\Support\AuditContext-ből jön: queue jobban
     * (ahol nincs bejelentkezett user és valódi kérés) a jobot indító
     * kérésé, nem null / a konzol 127.0.0.1-e.
     *
     * afterCommit(): tranzakción belül (pl. AccountDeletionService::
     * deleteAccount()) a job csak a commit után kerül a queue-ba - egy
     * visszagördült változásról így nem marad audit-bejegyzés. Tranzakción
     * kívül azonnal megy, mint eddig.
     */
    private static function queueAuditLog(Model $model, string $event, array $oldValues, array $newValues): void
    {
        $auditContext = app(AuditContext::class);

        RecordHybridAuditLogJob::dispatch(
            auditableType: $model::class,
            auditableId: (string) $model->getKey(),
            event: $event,
            userId: $auditContext->userId(),
            ipAddress: $auditContext->ipAddress(),
            oldValues: $oldValues,
            newValues: $newValues,
            timestamp: now()->toRfc3339String(true),
        )->onQueue(Queues::AUDIT_LOGS)->afterCommit();
    }
}
