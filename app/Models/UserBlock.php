<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy letiltás: a `blocker_id` letiltotta a `blocked_id` usert.
 *
 * A tábla elsődleges kulcsa az összetett (blocker_id, blocked_id), külön id
 * oszlop nincs. Az Eloquent nem ismer összetett kulcsot, ezért a modell nem
 * növekvő és kulcsnév nélküli; a getKey() a "blocker_id:blocked_id" szöveget
 * adja (ez az audit-naplók auditálható azonosítója, lásd HasQueuedAudits és
 * App\Services\UserAuditTrailService), a mentő/törlő lekérdezés pedig mindkét
 * oszlopra szűr (setKeysForSaveQuery()). A find(), a fresh(), a route model binding és a
 * példányon hívott delete() nem használható (utóbbi LogicException-t dob) - a
 * sorokat a blocker_id/blocked_id alapján kell lekérdezni és törölni, mint
 * App\Services\UserSafetyService::unblock(). Az ilyen lekérdezés-törlés nem
 * fut Eloquent-eseményt, ezért törlés-audit sem készül (a létrehozásé igen).
 */
#[Fillable(['blocker_id', 'blocked_id'])]
class UserBlock extends Model
{
    use HasQueuedAudits;

    protected $primaryKey = null;

    public $incrementing = false;

    /**
     * Az auditálható azonosító; lásd auditId().
     */
    public function getKey(): string
    {
        return self::auditId((int) $this->getAttribute('blocker_id'), (int) $this->getAttribute('blocked_id'));
    }

    public static function auditId(int $blockerId, int $blockedId): string
    {
        return $blockerId.':'.$blockedId;
    }

    /**
     * Mindkét kulcs-oszlopra szűr (az alap implementáció egyetlen kulcsot várna).
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        return $query
            ->where('blocker_id', '=', $this->original['blocker_id'] ?? $this->getAttribute('blocker_id'))
            ->where('blocked_id', '=', $this->original['blocked_id'] ?? $this->getAttribute('blocked_id'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }
}
