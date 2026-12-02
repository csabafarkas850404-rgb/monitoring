<?php

namespace App\Listeners;

use App\Enums\LoginMethod;
use App\Support\AuditContext;
use Illuminate\Auth\Events\Registered;

/**
 * A laravel/ui RegistersUsers::register() a Registered esemény után rögtön
 * bejelentkezteti az új usert - a "login" audit-esemény így a
 * "registration" belépési módot kapja (lásd LogSuccessfulLogin).
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class MarkRegistrationLogin
{
    public function __construct(private readonly AuditContext $auditContext) {}

    public function handle(Registered $event): void
    {
        $this->auditContext->loggingInWith(LoginMethod::Registration);
    }
}
