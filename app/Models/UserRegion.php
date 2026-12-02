<?php

namespace App\Models;

use App\Models\Concerns\CachedByUserId;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * A user utoljára megerősített infra-régiója (melyik datacenter - lásd
 * config/region-guard.php `region` kulcsa, APP_REGION env - szolgálta ki
 * legutóbb), a legal-compliance-beli users.default_region_code/
 * temp_region_code-tól (jogi joghatóság, ország-alapú) FÜGGETLEN fogalom.
 * Külön táblában, nem a users-en, hogy ne a users sorát írjuk minden
 * régióváltáskor - lásd App\Http\Middleware\EnsureRegionSwitchCooldown.
 *
 * A cached()/recordRegion() innen (nem hívónkénti duplikált cache-logikából)
 * szolgálja ki mind a EnsureRegionSwitchCooldown-t, mind a
 * App\Services\ChatService cross-region Redis-routingját, hogy a cache-kulcs
 * és -invalidáció garantáltan egy helyen, egyszer legyen definiálva.
 */
#[Fillable(['user_id', 'region_code', 'switched_at'])]
class UserRegion extends Model
{
    use CachedByUserId, HasQueuedAudits;

    /**
     * 1:1 a userrel: a user_id az elsődleges kulcs (nincs külön id oszlop) -
     * az audit-naplók auditálható azonosítója is a user_id.
     */
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return [
            'switched_at' => 'datetime',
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
     * A user UserRegion-je cache-ből (nyers attribútum-tömbként, lásd
     * User::findCached() mintáját). A "nincs sor" eredményt is cache-eljük
     * (false) - enélkül egy még régió nélküli usernél minden hívás (pl.
     * App\Support\RegionalRedis minden üzenetnél) MySQL-lekérdezés lenne;
     * a sor létrejöttekor a saved() hook eldobja.
     */
    public static function cached(int $userId): ?self
    {
        return self::cachedMany([$userId])->get($userId);
    }

    /**
     * A régió-tartózkodás cache-e a routingot (Redis, push) irányítja - egy
     * régióváltás után a másik régió se használja a régi bejegyzést.
     */
    protected static function replicatesCacheForgetToOtherRegions(): bool
    {
        return true;
    }

    protected static function userCachePrefix(): string
    {
        return 'user_region:';
    }

    protected static function userCacheTtl(): int
    {
        return (int) config('region-guard.cache_ttl');
    }

    /**
     * $rowIsMissing: a hívó már tudja (cached() null-t adott), hogy nincs
     * sor - ilyenkor egyből INSERT (createOrFirst), nem még egy SELECT
     * ugyanarra a sorra, amit a cached() a cache-hiánykor épp most kérdezett
     * le. Ha közben mégis létrejött (párhuzamos kérés, elavult cache), a
     * unique user_id miatt a createOrFirst a meglévő sort adja vissza, és
     * azt frissítjük.
     */
    public static function recordRegion(int $userId, string $regionCode, bool $rowIsMissing = false): self
    {
        $attributes = ['region_code' => $regionCode, 'switched_at' => now()];

        if (! $rowIsMissing) {
            return self::updateOrCreate(['user_id' => $userId], $attributes);
        }

        $record = self::query()->createOrFirst(['user_id' => $userId], $attributes);

        if (! $record->wasRecentlyCreated) {
            $record->update($attributes);
        }

        return $record;
    }
}
