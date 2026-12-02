<?php

namespace App\Services;

use App\DTOs\PhoneLoginOutcome;
use App\Enums\PhoneLoginStatus;
use App\Models\User;
use App\Support\LoginMethods;
use App\Support\PhoneNumber;
use Illuminate\Validation\ValidationException;

/**
 * Az SMS-es belépés csatornafüggetlen döntései: a webes
 * App\Http\Controllers\Auth\PhoneLoginController (session) és a mobil API
 * App\Http\Controllers\Api\PhoneLoginController (challenge_id) közösen
 * használja. A SMS-kód kezelése a PhoneCodeService-ben, a régóta nem igazolt
 * számok e-mailes megerősítése a PhoneLoginStepUpService-ben van.
 */
class PhoneLoginService
{
    public function __construct(
        private readonly PhoneLoginStepUpService $stepUp,
        private readonly LoginLinkService $loginLinks,
    ) {}

    /**
     * A beírt számot E.164 alakra hozza, és ellenőrzi, hogy az ország szerepel-e
     * az SMS-küldésre engedélyezettek között (config('login.sms.allowed_countries')).
     * A nemzeti formátumú számot az $preferredRegion, majd az engedélyezett
     * országok szerint értelmezi.
     *
     * @return string E.164 formátum
     *
     * @throws ValidationException a 'phone' mezőn
     */
    public function resolveNumber(string $input, string $preferredRegion): string
    {
        $allowedCountries = config('login.sms.allowed_countries');
        $phoneNumber = PhoneNumber::normalizeWithFallback($input, $preferredRegion, $allowedCountries);

        if ($phoneNumber === null) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_login.invalid_phone')]);
        }

        if (! in_array(PhoneNumber::region($phoneNumber), $allowedCountries, true)) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_login.country_not_supported')]);
        }

        return $phoneNumber;
    }

    /**
     * A kóddal igazolt szám utáni teendő: meglévő fiók beléptetése, a régóta
     * nem igazolt számnál az e-mailes megerősítés elindítása, vagy új user.
     *
     * A belépés maga (session vagy token) a hívóé: itt csak a szám igazolásának
     * ideje frissül. A megerősítő linkkel megnyíló belépést (LoginLinkController)
     * a $challengeId-hez köti: a web a sessionhöz (null), az API a
     * challenge_id-hez.
     */
    public function handleVerifiedNumber(string $phoneNumber, ?string $challengeId = null): PhoneLoginOutcome
    {
        $user = User::findByPhone($phoneNumber);

        if ($user === null) {
            return PhoneLoginOutcome::of(PhoneLoginStatus::NewUser);
        }

        if (! $this->stepUp->isRequiredFor($user)) {
            $this->stepUp->markPhoneConfirmed($user);

            return PhoneLoginOutcome::signedIn($user);
        }

        // A fiók számát régóta nem igazolta senki: az SMS-kód mellé a fiók
        // e-mail-címére küldött belépő link is kell. A címet szándékosan nem
        // mutatjuk meg - ha a számot újra kiosztották, az új tulajdonos ne
        // tudja meg az előző gazdája e-mail-címét.
        if (! LoginMethods::isEnabled('email_link')) {
            return PhoneLoginOutcome::of(PhoneLoginStatus::EmailConfirmationUnavailable);
        }

        $challengeId === null
            ? $this->stepUp->remember($user)
            : $this->stepUp->rememberForChallenge($user, $challengeId);

        $this->loginLinks->sendLink($user->email, $user);

        return PhoneLoginOutcome::of(PhoneLoginStatus::EmailConfirmationSent);
    }
}
