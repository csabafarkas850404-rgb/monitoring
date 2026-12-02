<?php

namespace App\Listeners;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;

/**
 * A jelszó-visszaállítás ("elfelejtett jelszó") ténye önmagában NEM
 * jelenne meg a HasQueuedAudits-en keresztül: a User modell 'password'
 * mezője #[Hidden] (lásd App\Traits\HasQueuedAudits::auditableAttributes),
 * így egy tisztán jelszó-módosító 'updated' esemény old/new_values-a
 * teljesen kiürülne, és a trait szándékosan NEM diszpécselne jobot egy
 * ilyen "üres" változáshoz. Ez a listener pótolja ezt - magát a TÉNYT
 * naplózza (hogy mikor/honnan történt jelszó-visszaállítás), a jelszó
 * értékét (még hash-elve sem) sehol nem tartalmazza.
 */
class LogPasswordReset
{
    use DispatchesAuthAudit;

    public function handle(PasswordReset $event): void
    {
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $event->user->getAuthIdentifier(),
            event: 'password_reset',
            userId: $event->user->getAuthIdentifier(),
            ipAddress: request()->ip(),
        );
    }
}
