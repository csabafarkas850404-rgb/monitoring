<?php

namespace App\Enums;

/**
 * Mire kérték az SMS-kódot (lásd App\Services\PhoneCodeService) - a kód
 * célonként külön él, így a belépés és a fiókhoz adás kódja nem írja felül
 * egymást.
 */
enum PhoneCodePurpose: string
{
    /** Belépés/regisztráció (App\Http\Controllers\Auth\PhoneLoginController). */
    case Login = 'login';

    /** Telefonszám hozzáadása a fiókhoz (App\Http\Controllers\AccountPhoneController). */
    case AccountPhone = 'account_phone';
}
