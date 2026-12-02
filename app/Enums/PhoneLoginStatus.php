<?php

namespace App\Enums;

/**
 * Egy igazolt (SMS-kóddal bizonyított) telefonszámmal indított belépés
 * kimenete - lásd App\Services\PhoneLoginService::handleVerifiedNumber().
 */
enum PhoneLoginStatus
{
    /**
     * A számhoz tartozó fiók beléptethető.
     */
    case SignedIn;

    /**
     * A fiók számát régóta nem igazolták (lásd PhoneLoginStepUpService): az
     * SMS-kód mellé a fiók e-mail-címére küldött belépő link is kell, azt
     * most küldtük el.
     */
    case EmailConfirmationSent;

    /**
     * Ugyanez, de a belépő link ki van kapcsolva, nincs mivel megerősíteni.
     */
    case EmailConfirmationUnavailable;

    /**
     * A számhoz nincs fiók: a regisztrációt be kell fejezni.
     */
    case NewUser;
}
