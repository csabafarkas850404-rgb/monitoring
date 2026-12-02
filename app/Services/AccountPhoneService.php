<?php

namespace App\Services;

use App\Enums\AbuseSignalKind;
use App\Models\User;
use App\Support\LoginMethods;

/**
 * A fiókhoz adott telefonszám csatornafüggetlen szabályai: a webes
 * App\Http\Controllers\AccountPhoneController és a mobil API
 * App\Http\Controllers\Api\AccountPhoneController közösen használja. A kód
 * kiküldése és ellenőrzése a PhoneCodeService-ben van.
 */
class AccountPhoneService
{
    public function __construct(private readonly AbuseSignalService $abuseSignals) {}

    /**
     * Hogy a szám egy másik fiókhoz tartozik-e, SZÁNDÉKOSAN csak a kód
     * ellenőrzése után derülhet ki, a szám birtokosának: korábban elárulva
     * bármelyik belépett user SMS nélkül végigpróbálhatná, kinek van fiókja
     * egy adott telefonszámmal.
     */
    public function isTakenByAnotherUser(string $phoneNumber, int $userId): bool
    {
        $owner = User::findByPhone($phoneNumber);

        return $owner !== null && $owner->id !== $userId;
    }

    /**
     * Beállítja a fiók igazolt számát. A $user TELJES modell kell legyen
     * (a mobil API-n nem a JWT-claimekből épített részleges).
     */
    public function attach(User $user, string $phoneNumber): void
    {
        $user->setVerifiedPhone($phoneNumber);
        $user->save();

        // Tiltott fiók telefonszámát igazoló fiók korlátozott lesz (admin dönt) - lásd AbuseSignalService.
        $this->abuseSignals->recordAndEnforce($user, AbuseSignalKind::Phone, $phoneNumber);
    }

    /**
     * Az utolsó belépési mód nem törölhető (lásd User::hasSignInMethodBesides()).
     * Kikapcsolt SMS-belépésnél a szám nem belépési mód, ilyenkor mindig törölhető.
     */
    public function canRemove(User $user): bool
    {
        return ! LoginMethods::isEnabled('sms') || $user->hasSignInMethodBesides(phone: true);
    }

    public function remove(User $user): void
    {
        $user->setVerifiedPhone(null);
        $user->save();
    }
}
