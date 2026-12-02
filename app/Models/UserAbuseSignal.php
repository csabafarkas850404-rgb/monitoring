<?php

namespace App\Models;

use App\Enums\AbuseSignalKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy élő fiókhoz tartozó kártya-/telefon-jel hash-e - lásd
 * App\Services\AbuseSignalService. Nyers érték nem tárolódik.
 *
 * @property int $id
 * @property int $user_id
 * @property AbuseSignalKind $kind
 * @property string $value_hash
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $cleared_at
 */
#[Fillable(['user_id', 'kind', 'value_hash', 'first_seen_at', 'last_seen_at', 'cleared_at'])]
class UserAbuseSignal extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AbuseSignalKind::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
