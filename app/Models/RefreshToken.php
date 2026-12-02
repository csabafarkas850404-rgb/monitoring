<?php

namespace App\Models;

use Database\Factories\RefreshTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy API-bejelentkezés (eszköz) refresh tokenje - lásd App\Services\
 * RefreshTokenService. Bejelentkezésenként egy sor: a rotáció ezt írja
 * felül, a kijelentkezés és a lopás-gyanú törli. SZÁNDÉKOSAN nincs rajta
 * HasQueuedAudits: aktív userenként 5 percenként egy audit-esemény lenne.
 * A belépés/kijelentkezés a Login/Logout eseményeken át így is az audit
 * naplóba kerül.
 *
 * @property int $id
 * @property int $user_id
 * @property string $family_id
 * @property string $token_hash
 * @property string|null $previous_token_hash
 * @property Carbon|null $rotated_at
 * @property string|null $successor_ciphertext
 * @property Carbon $expires_at
 */
#[Fillable(['user_id', 'family_id', 'token_hash', 'previous_token_hash', 'rotated_at', 'successor_ciphertext', 'expires_at'])]
class RefreshToken extends Model
{
    /** @use HasFactory<RefreshTokenFactory> */
    use HasFactory, MassPrunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rotated_at' => 'datetime',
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
     * A visszavont bejelentkezések sora azonnal törlődik (lásd
     * RefreshTokenService), ide csak a lejártak maradnak. MassPrunable:
     * a napi model:prune DELETE ... LIMIT adagokban töröl, a sorok
     * egyenkénti betöltése nélkül.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<=', now());
    }
}
