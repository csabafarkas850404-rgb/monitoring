<?php

namespace App\Support;

use App\Jobs\RecordHybridAuditLogJob;

/**
 * Olyan admin-művelet auditja, amely nem Eloquent modellt ír (ezért a
 * HasQueuedAudits trait nem látja): értesítés küldése, diagnosztikai napló
 * ürítése. Az aktor és az IP az AuditContext-ből jön, mint a traitnél.
 */
final class AdminActionAudit
{
    /** A diagnosztikai naplók ürítésének közös eseményneve (az auditableId a napló neve). */
    public const string LOG_CLEARED = 'admin_log_cleared';

    /**
     * @param  array<string, mixed>  $newValues  az AuditRedaction-ön átfut
     */
    public static function record(string $auditableType, string $auditableId, string $event, array $newValues = []): void
    {
        $auditContext = app(AuditContext::class);

        RecordHybridAuditLogJob::dispatch(
            auditableType: $auditableType,
            auditableId: $auditableId,
            event: $event,
            userId: $auditContext->userId(),
            ipAddress: $auditContext->ipAddress(),
            oldValues: [],
            newValues: AuditRedaction::redact($newValues),
            timestamp: now()->toRfc3339String(true),
        )->onQueue(Queues::AUDIT_LOGS);
    }

    /**
     * Egy diagnosztikai napló (kérés-, DB-, cache-, DynamoDB-, külső API-napló)
     * ürítése: ki, mikor és hány bejegyzést törölt.
     *
     * @param  array<string, int>  $deletedCounts  tárolónként a törölt bejegyzések száma
     */
    public static function logCleared(string $logName, array $deletedCounts): void
    {
        self::record('AdminLog', $logName, self::LOG_CLEARED, ['deleted' => $deletedCounts]);
    }
}
