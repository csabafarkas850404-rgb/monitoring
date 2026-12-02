<?php

namespace App\Enums;

/**
 * Hogyan jelentkezett be a user - a "login" audit-esemény new_values.method
 * mezője (lásd App\Listeners\LogSuccessfulLogin és
 * App\Support\AuditContext::loggingInWith()).
 */
enum LoginMethod: string
{
    case Password = 'password';
    case Registration = 'registration';
    case PasswordReset = 'password_reset';
    /**
     * Jelszó nélküli, aktiválatlan fiók aktiválása a levél aláírt linkjével a
     * mobil API-n (POST /api/v1/auth/email/verify) - fiókátvétel, lásd
     * App\Services\UnverifiedAccountClaimService.
     */
    case EmailVerification = 'email_verification';
    case EmailLink = 'email_link';
    case Sms = 'sms';
    case Social = 'social';
    /**
     * Admin átjelentkezése egy user nevében (és vissza) - nem valódi
     * bejelentkezés, külön impersonation_* esemény rögzíti.
     */
    case Impersonation = 'impersonation';
    /**
     * Lejárt session után a "remember me" cookie alapján visszaléptetett
     * user (a SessionGuard ilyenkor is Login eseményt küld).
     */
    case RememberCookie = 'remember_cookie';
}
