<?php

namespace App\Listeners\Concerns;

use App\Jobs\RecordHybridAuditLogJob;
use App\Support\Queues;

/**
 * Az auth-eseményeket (sikeres/sikertelen login, lockout, logout, jelszó-
 * reset) naplózó Listenerek (lásd App\Listeners\Log*) közös
 * RecordHybridAuditLogJob-diszpécselése - ezek NEM Eloquent modell
 * created/updated/deleted eseményei (lásd App\Traits\HasQueuedAudits), ezért
 * itt közvetlenül kell diszpécselni, mindegyik listenernél ugyanazzal a
 * "üres oldValues + audit-logs queue" mintával.
 *
 * A $newValues-t a hívó felelőssége előre App\Support\AuditRedaction-en
 * átfuttatni, ha érzékeny mezőt (pl. attempted_email) tartalmazhat - ezt
 * SZÁNDÉKOSAN nem a trait végzi el automatikusan, hogy a redact-hívás a
 * hívó oldalon látható/ellenőrizhető maradjon.
 */
trait DispatchesAuthAudit
{
    protected function dispatchAuthAudit(
        string $auditableType,
        string $auditableId,
        string $event,
        ?int $userId,
        ?string $ipAddress,
        array $newValues = [],
    ): void {
        RecordHybridAuditLogJob::dispatch(
            auditableType: $auditableType,
            auditableId: $auditableId,
            event: $event,
            userId: $userId,
            ipAddress: $ipAddress,
            oldValues: [],
            newValues: $newValues,
            timestamp: now()->toRfc3339String(true),
        )->onQueue(Queues::AUDIT_LOGS);
    }
}
