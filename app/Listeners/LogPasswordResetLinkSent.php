<?php

namespace App\Listeners;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Auth\Events\PasswordResetLinkSent;

/**
 * Jelszó-visszaállító link kiküldése - a user maga kérte ("Elfelejtett
 * jelszó", ilyenkor nincs aktor), vagy egy admin küldte ki
 * (AdminUserController::sendPasswordReset(), ilyenkor az admin az aktor).
 * Maga a visszaállítás külön esemény (LogPasswordReset).
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class LogPasswordResetLinkSent
{
    use DispatchesAuthAudit;

    public function __construct(private readonly AuditContext $auditContext) {}

    public function handle(PasswordResetLinkSent $event): void
    {
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $event->user->getAuthIdentifier(),
            event: 'password_reset_link_sent',
            userId: $this->auditContext->userId(),
            ipAddress: $this->auditContext->ipAddress(),
        );
    }
}
