<?php

namespace App\Enums;

/**
 * A bejelentkezett usert a funkciók elől elzáró "kapuk" - a webes Ensure*
 * middleware-ek és az API 403-as hibakódjai (az 'error' mező értéke) közös
 * felsorolása. A döntés logikája az App\Services\AccessGateService-ben van.
 *
 * Az esetek sorrendje a kiértékelés sorrendje (lásd AccessGateService::
 * firstFailingGate()), ami megegyezik a webes middleware-ek sorrendjével
 * (bootstrap/app.php): felfüggesztés, e-mail, régiózár, jogi kapu, profil.
 */
enum AccessGate: string
{
    case AccountSuspended = 'account_suspended';
    case EmailNotVerified = 'email_not_verified';
    case RegionSwitchCooldown = 'region_switch_cooldown';
    case RegionCheckRequired = 'region_check_required';
    case LegalAcceptanceRequired = 'legal_acceptance_required';
    case ProfileIncomplete = 'profile_incomplete';

    public function message(): string
    {
        return __('api-auth.'.$this->value);
    }
}
