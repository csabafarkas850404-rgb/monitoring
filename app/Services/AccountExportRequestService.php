<?php

namespace App\Services;

use App\Enums\AccountExportStatus;
use App\Jobs\GenerateAccountExportJob;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\AccountExport;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Az adatexport kérése és letöltése (a fájlt a GenerateAccountExportJob írja):
 * a webes és a mobil API végpontok közös belépési pontja. A kérés és a letöltés
 * is audit-eseményt hagy (a job-ban nincs kérés-kontextus, ezért az IP-t itt, a
 * kérés és a letöltés pillanatában rögzítjük).
 */
class AccountExportRequestService
{
    use DispatchesAuthAudit;

    public function __construct(private readonly AuditContext $auditContext) {}

    /**
     * Új export kérése: létrehozza vagy újrahasznosítja a user sorát, és elindítja a jobot.
     * Ha már van függő/futó export, nem indít újat.
     *
     * @return array{0: AccountExport, 1: bool} a sor, és hogy ez a hívás indított-e új exportot
     */
    public function request(User $user): array
    {
        try {
            $export = DB::transaction(function () use ($user): ?AccountExport {
                $export = AccountExport::query()->lockForUpdate()->find($user->id);

                if ($export?->isInProgress()) {
                    return null;
                }

                // Az előző fájl útvonala a sorban marad: a job az új fájl megírása UTÁN törli.
                $attributes = [
                    'status' => AccountExportStatus::Pending,
                    'region_code' => config('region-guard.region') ?: null,
                    'size_bytes' => null,
                    'requested_at' => now(),
                    'completed_at' => null,
                    'expires_at' => null,
                ];

                if ($export === null) {
                    return AccountExport::create(['user_id' => $user->id, 'path' => null, ...$attributes]);
                }

                $export->forceFill($attributes)->save();

                return $export;
            });
        } catch (UniqueConstraintViolationException) {
            // Két párhuzamos első kérés: a másik nyert, az ő jobja dolgozik.
            $export = null;
        }

        if ($export === null) {
            return [AccountExport::query()->findOrFail($user->id), false];
        }

        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'account_export_requested',
            userId: $this->auditContext->userId(),
            ipAddress: $this->auditContext->ipAddress(),
        );

        GenerateAccountExportJob::dispatch($user->id);

        return [$export, true];
    }

    /**
     * A user saját, kész és le nem járt exportjának fájlja; null, ha nincs ilyen.
     * A letöltés auditálása a hívó dolga (downloadStream() után), hogy hibás olvasás ne naplózzon letöltést.
     *
     * @return resource|null
     */
    public function downloadStream(AccountExport $export)
    {
        if (! $export->isDownloadable()) {
            return null;
        }

        return Storage::disk(config('account-export.disk'))->readStream($export->path) ?: null;
    }

    /**
     * GDPR 15. cikk: a letöltés maga is nyomot hagy (ki, mikor, honnan töltötte le a fiók teljes
     * adatát) - pl. egy feltört fiókból történt adatlopás így visszakövethető.
     */
    public function auditDownload(User $user): void
    {
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'account_exported',
            userId: $this->auditContext->userId(),
            ipAddress: $this->auditContext->ipAddress(),
        );
    }
}
