<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Models\User;
use App\Services\UserRegistrationService;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A jelszó nélküli webes regisztrációk (social: SocialLoginController, SMS:
 * PhoneLoginController) közös lezárása: a user létrehozása a közös
 * App\Services\UserRegistrationService-szel (régió, jogi elfogadások naplója,
 * profil - tranzakcióban), majd a Registered esemény és a GA4 jelzés.
 */
trait CreatesRegisteredUser
{
    /**
     * A Registered esemény (megerősítő levél, audit) csak a sikeres tranzakció
     * után megy ki.
     *
     * @param  array<string, mixed>  $data  a validált űrlap (name, birthdate, gender, country_code, jogi checkboxok)
     * @param  string|null  $verifiedPhone  a már megerősített telefonszám (telefonos regisztráció)
     * @param  (Closure(User): void)|null  $completeRegistration  a hívó saját írásai, ugyanabban a tranzakcióban
     */
    protected function createRegisteredUser(array $data, string $email, bool $emailVerified, ?string $verifiedPhone = null, ?Closure $completeRegistration = null): User
    {
        try {
            $user = app(UserRegistrationService::class)->registerPasswordless($data, $email, $emailVerified, $verifiedPhone, $completeRegistration);
        } catch (UniqueConstraintViolationException $e) {
            // Versenyhelyzet (foglalt cím / telefonszám / social azonosító): űrlaphiba, nem 500.
            throw UserRegistrationService::validationExceptionForUniqueViolation($e);
        }

        // Mint a jelszavas regisztráció (RegisterController, RegistersUsers):
        // a Registered esemény küldi a megerősítő levelet, ha a cím még nincs
        // igazolva (keretrendszer: SendEmailVerificationNotification), és
        // jelöli a regisztrációt az auditban (MarkRegistrationLogin); a
        // ga_sign_up a GA4 "sign_up" eseményét (lásd RegisterController::create()).
        event(new Registered($user));
        session(['ga_sign_up' => true]);

        return $user;
    }
}
