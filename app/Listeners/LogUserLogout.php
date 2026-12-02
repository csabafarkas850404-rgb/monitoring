<?php

namespace App\Listeners;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Support\AuditRedaction;
use Illuminate\Auth\Events\Logout;

class LogUserLogout
{
    use DispatchesAuthAudit;

    public function handle(Logout $event): void
    {
        // A user elméletileg null lehet (pl. már lejárt/érvénytelen session
        // kijelentkeztetésekor) - nincs mit auditálni, ha nem tudjuk kihez
        // kötni.
        if (! $event->user) {
            return;
        }

        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $event->user->getAuthIdentifier(),
            event: 'logout',
            userId: $event->user->getAuthIdentifier(),
            ipAddress: request()->ip(),
            newValues: AuditRedaction::redact(['guard' => $event->guard]),
        );
    }
}
