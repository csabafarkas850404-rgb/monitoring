<?php

namespace App\Listeners;

use App\Enums\LoginMethod;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\DynamoAuditLog;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\AuditRedaction;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * Sikeres bejelentkezés auditálása - bármelyik belépési módnál (jelszó,
 * belépési link, SMS, social, regisztráció utáni, jelszó-reset utáni,
 * API) ugyanez a Login esemény jön. Hogy melyikből, azt a belépést végző
 * kód előtte jelzi (AuditContext::loggingInWith()); a "remember me"
 * cookie-s visszaléptetést a guard maga jelzi (viaRemember()).
 *
 * Az admin átjelentkezése (impersonation) nem valódi bejelentkezés: azt az
 * AdminUserController / ImpersonateController külön impersonation_*
 * eseményként rögzíti, itt kimarad (a napi login-számlálásba sem kerül).
 *
 * Ez a fajta esemény NEM egy Eloquent modell created/updated/deleted
 * eseménye (lásd App\Traits\HasQueuedAudits) - a bejelentkezés önmagában
 * nem ír a User rekordba -, ezért itt közvetlenül a
 * RecordHybridAuditLogJob-ot diszpécseljük (lásd DispatchesAuthAudit).
 */
class LogSuccessfulLogin
{
    use DispatchesAuthAudit;

    public function __construct(private readonly AuditContext $auditContext) {}

    public function handle(Login $event): void
    {
        $pendingLogin = $this->auditContext->pullPendingLogin();

        if ($pendingLogin !== null && $pendingLogin['method'] === LoginMethod::Impersonation) {
            return;
        }

        $method = $this->isViaRememberCookie($event->guard) ? LoginMethod::RememberCookie : $pendingLogin['method'] ?? null;

        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $event->user->getAuthIdentifier(),
            event: DynamoAuditLog::LOGIN_EVENT,
            userId: $event->user->getAuthIdentifier(),
            ipAddress: request()->ip(),
            newValues: AuditRedaction::redact(array_filter([
                'guard' => $event->guard,
                'remember' => $event->remember,
                'method' => $method?->value,
                'provider' => $pendingLogin['provider'] ?? null,
            ], fn (mixed $value) => $value !== null)),
        );
    }

    /**
     * A session guard a "remember me" cookie-s visszaléptetéskor is Login
     * eseményt küld - ezt a guard viaRemember()-je különbözteti meg egy
     * valódi belépéstől. Az állapotmentes 'jwt' guardnak nincs ilyen.
     */
    private function isViaRememberCookie(string $guard): bool
    {
        $guardInstance = Auth::guard($guard);

        return method_exists($guardInstance, 'viaRemember') && $guardInstance->viaRemember();
    }
}
