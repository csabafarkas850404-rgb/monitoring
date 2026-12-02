<?php

namespace App\Models;

use App\Enums\AccountExportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy user GDPR adatexportja (userenként egy sor) - lásd
 * App\Services\AccountExportRequestService és App\Jobs\GenerateAccountExportJob.
 *
 * Nem naplózott modell (nincs HasQueuedAudits): a kérés és a letöltés külön,
 * explicit audit-esemény (account_export_requested, account_exported), a
 * státuszváltások technikai állapotok.
 *
 * @property int $user_id
 * @property AccountExportStatus $status
 * @property string|null $region_code
 * @property string|null $path
 * @property int|null $size_bytes
 * @property Carbon $requested_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 */
#[Fillable(['user_id', 'status', 'region_code', 'path', 'size_bytes', 'requested_at', 'completed_at', 'expires_at'])]
class AccountExport extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AccountExportStatus::class,
            'size_bytes' => 'integer',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A fájl letölthető: kész, van útvonala, és még nem járt le.
     */
    public function isDownloadable(): bool
    {
        return $this->status === AccountExportStatus::Ready
            && $this->path !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /**
     * Függő vagy futó, és nem "elakadt": az elakadt sor (elveszett job) nem
     * zárhatja ki örökre a usert az újrakérésből - lásd config('account-export.stale_after_minutes').
     */
    public function isInProgress(): bool
    {
        return in_array($this->status, [AccountExportStatus::Pending, AccountExportStatus::Processing], true)
            && $this->requested_at->gt(now()->subMinutes((int) config('account-export.stale_after_minutes')));
    }
}
