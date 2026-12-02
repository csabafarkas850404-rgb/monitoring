<?php

namespace App\Models;

use App\Enums\AbuseBlocklistReason;
use App\Enums\AbuseSignalKind;
use Database\Factories\AbuseBlocklistEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Egy megőrzött jel (e-mail, kártya, eszköz) HMAC-hash-e - lásd App\Services\AbuseBlocklistService.
 *
 * @property int $id
 * @property AbuseSignalKind $kind
 * @property string $value_hash
 * @property AbuseBlocklistReason $reason
 * @property Carbon|null $expires_at
 */
#[Fillable(['kind', 'value_hash', 'reason', 'expires_at'])]
class AbuseBlocklistEntry extends Model
{
    /** @use HasFactory<AbuseBlocklistEntryFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AbuseSignalKind::class,
            'reason' => AbuseBlocklistReason::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }

    /**
     * A lejárt sorok napi törlése (model:prune, lásd routes/console.php).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }
}
