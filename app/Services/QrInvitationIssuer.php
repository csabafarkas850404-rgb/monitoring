<?php

namespace App\Services;

use App\Exceptions\MaxQrInvitationsReachedException;
use App\Exceptions\MonthlyQrInvitationLimitReachedException;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Support\AuditRedaction;
use App\Support\Queues;
use Closure;
use Illuminate\Support\Carbon;

/**
 * QR-meghívó kiállítása a kvóta-túllépés auditálásával - a webes QrController::
 * invite() és a mobil API (Api\QrInvitationController::store()) közös útja.
 *
 * A QrService napi/havi kerete tisztán Cache-alapú állapot, semmilyen Eloquent
 * modellt nem ír - a HasQueuedAudits trait (App\Traits) ezt emiatt nem látná,
 * ezért itt auditáljuk explicit. Az ismétlődő limit-túllépés visszaélésre
 * (pl. tömeges meghívó-generálás) utalhat. A kivétel az audit után tovább
 * dobódik, a hívó dönt a válaszról.
 */
class QrInvitationIssuer
{
    public function __construct(private readonly QrService $qrService) {}

    /**
     * Webes változat: a renderelt QR-képpel.
     *
     * @return array{qr_code: mixed, token: string}
     *
     * @throws MaxQrInvitationsReachedException
     * @throws MonthlyQrInvitationLimitReachedException
     */
    public function issueWithImage(User $user, ?string $ipAddress): array
    {
        return $this->auditingOverruns($user, $ipAddress, fn (): array => $this->qrService->generateForUser($user));
    }

    /**
     * API-változat: kép nélkül (az app maga rajzolja), a lejárattal.
     *
     * @return array{token: string, expires_at: Carbon}
     *
     * @throws MaxQrInvitationsReachedException
     * @throws MonthlyQrInvitationLimitReachedException
     */
    public function issue(User $user, ?string $ipAddress): array
    {
        return $this->auditingOverruns($user, $ipAddress, fn (): array => $this->qrService->issueTokenForUser($user));
    }

    /**
     * @template T of array
     *
     * @param  Closure(): T  $generate
     * @return T
     */
    private function auditingOverruns(User $user, ?string $ipAddress, Closure $generate): array
    {
        try {
            return $generate();
        } catch (MaxQrInvitationsReachedException $e) {
            // $e->usedCount: a QrService már kiszámolta ezt, mielőtt dobta a
            // kivételt - itt nem kérdezzük le újra ugyanazt Redis-ből.
            $this->audit($user, $ipAddress, 'qr_daily_limit_exceeded', $e->usedCount);

            throw $e;
        } catch (MonthlyQrInvitationLimitReachedException $e) {
            $this->audit($user, $ipAddress, 'qr_monthly_limit_exceeded', $e->usedCount);

            throw $e;
        }
    }

    private function audit(User $user, ?string $ipAddress, string $event, int $usedCount): void
    {
        RecordHybridAuditLogJob::dispatch(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: $event,
            userId: $user->id,
            ipAddress: $ipAddress,
            oldValues: [],
            newValues: AuditRedaction::redact(['used' => $usedCount]),
            timestamp: now()->toRfc3339String(true),
        )->onQueue(Queues::AUDIT_LOGS);
    }
}
