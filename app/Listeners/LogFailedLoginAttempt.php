<?php

namespace App\Listeners;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Support\AuditRedaction;
use Illuminate\Auth\Events\Failed;

/**
 * Sikertelen bejelentkezési kísérlet auditálása - brute-force/credential-
 * stuffing elleni utólagos vizsgálathoz (pl. "hányszor próbálkoztak ez
 * ellen a fiók ellen az elmúlt napokban").
 *
 * FONTOS: a $event->credentials tömb a JELSZÓT IS tartalmazza (ezért van
 * #[SensitiveParameter]-rel jelölve az eseményen) - ebből SOHA nem szabad
 * mást kiolvasni/naplózni, mint az e-mail mezőt. Az összeállított
 * newValues-t emiatt (védelmi hálóként, arra az esetre, ha ez valaha
 * bővülne) még az App\Support\AuditRedaction-en is átfuttatjuk.
 */
class LogFailedLoginAttempt
{
    use DispatchesAuthAudit;

    public function handle(Failed $event): void
    {
        // Normalizálva: az AuthEvent bejegyzés kulcsa az email, és a fiók
        // törlésekor ugyanígy normalizált címmel keressük meg (lásd
        // UserAuditTrailService::resolveIds()).
        $attemptedEmail = is_string($event->credentials['email'] ?? null)
            ? mb_strtolower(trim($event->credentials['email']))
            : 'unknown';

        // Ha a megadott e-mail egy létező userhez tartozik (csak a jelszó
        // volt hibás), a user saját audit előzményéhez kötjük - ott a
        // legértékesebb, mert a userre nézve is látszik, ha valaki
        // próbálkozik feltörni a fiókját. Ha az e-mail cím nem is létezik,
        // nincs valódi User, akihez köthetnénk - egy logikai "AuthEvent"
        // típus alatt, az e-mail címmel mint azonosítóval naplózzuk.
        if ($event->user instanceof User) {
            $auditableType = User::class;
            $auditableId = (string) $event->user->getAuthIdentifier();
        } else {
            $auditableType = 'AuthEvent';
            $auditableId = $attemptedEmail;
        }

        $this->dispatchAuthAudit(
            auditableType: $auditableType,
            auditableId: $auditableId,
            event: 'login_failed',
            userId: $event->user instanceof User ? $event->user->getAuthIdentifier() : null,
            ipAddress: request()->ip(),
            newValues: AuditRedaction::redact(['guard' => $event->guard, 'attempted_email' => $attemptedEmail]),
        );
    }
}
