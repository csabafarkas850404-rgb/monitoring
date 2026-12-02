<?php

namespace App\Models;

use App\Enums\ExpirationCategory;
use App\Traits\HasQueuedAudits;
use Carbon\CarbonImmutable;
use Database\Factories\ExpirationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Egy lejárattal rendelkező dolog (tanúsítvány, domain, API-kulcs,
 * szerződés...) az admin "Lejáratok" oldalán - kézzel felvett (auto_key
 * null), vagy App\Services\ExpirationService által automatikusan
 * karbantartott (auto_key kitöltve) tétel. Az emlékeztetőket
 * App\Console\Commands\CheckExpirationsCommand küldi.
 *
 * Az auto_key és a notified_days_before szándékosan nem tömegesen
 * kitölthető - ezeket csak a rendszer írja.
 */
#[Fillable(['name', 'category', 'expires_on', 'notes'])]
class Expiration extends Model
{
    /** @use HasFactory<ExpirationFactory> */
    use HasFactory, HasQueuedAudits;

    protected function casts(): array
    {
        return [
            'category' => ExpirationCategory::class,
            'expires_on' => 'immutable_date',
            'notified_days_before' => 'array',
        ];
    }

    /**
     * Ha a lejárati dátum módosul (megújítás), az emlékeztetők újraindulnak.
     */
    protected static function booted(): void
    {
        static::saving(function (Expiration $expiration): void {
            if ($expiration->isDirty('expires_on')) {
                $expiration->notified_days_before = [];
            }
        });
    }

    public function isAutomatic(): bool
    {
        return $this->auto_key !== null;
    }

    /**
     * Hány nap van még a lejáratig (lejárt tételnél negatív).
     */
    public function daysLeft(): int
    {
        return (int) CarbonImmutable::today()->diffInDays($this->expires_on, false);
    }

    public function wasNotifiedAt(int $daysBefore): bool
    {
        return in_array($daysBefore, $this->notified_days_before ?? [], true);
    }

    public function markNotifiedAt(int $daysBefore): void
    {
        $this->notified_days_before = [...($this->notified_days_before ?? []), $daysBefore];
        $this->save();
    }
}
