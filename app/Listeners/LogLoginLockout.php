<?php

namespace App\Listeners;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Support\AuditRedaction;
use Illuminate\Auth\Events\Lockout;

/**
 * A LoginController AuthenticatesUsers traitje (lásd
 * vendor/laravel/ui ThrottlesLogins) ezt váltja ki, amikor egy adott
 * email+IP kombináció túl sok sikertelen bejelentkezést próbált - erős
 * brute-force jelzés, mindenképp auditálandó.
 */
class LogLoginLockout
{
    use DispatchesAuthAudit;

    public function handle(Lockout $event): void
    {
        // Normalizálva - lásd LogFailedLoginAttempt.
        $attemptedEmail = is_string($event->request->input('email'))
            ? mb_strtolower(trim($event->request->input('email')))
            : 'unknown';

        $this->dispatchAuthAudit(
            auditableType: 'AuthEvent',
            auditableId: $attemptedEmail,
            event: 'login_lockout',
            userId: null,
            ipAddress: $event->request->ip(),
            newValues: AuditRedaction::redact(['attempted_email' => $attemptedEmail]),
        );
    }
}
