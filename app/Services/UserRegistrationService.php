<?php

namespace App\Services;

use App\Models\LegalCountry;
use App\Models\Profile;
use App\Models\User;
use App\Rules\EmailNotBlocklisted;
use App\Rules\NotDisposableEmail;
use App\Support\LoginMethods;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Az új fiók létrehozásának közös része: régió, jogi elfogadások naplója,
 * (jelszó nélküli regisztrációnál) a profil. A webes regisztráció (App\Http\
 * Controllers\Auth\RegisterController, SocialLoginController,
 * PhoneLoginController) és a mobil API (App\Http\Controllers\Api\
 * RegisterController, SocialLoginController) is ezt hívja.
 *
 * A Registered eseményt, a GA4 sign_up jelzést és a bejelentkeztetést a
 * hívó végzi: azok a csatornától (session vagy token) függenek.
 */
class UserRegistrationService
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    /**
     * A jelszavas regisztráció mezőinek szabályai - a webes űrlap (ehhez jön
     * a Turnstile és a honeypot) és a mobil API közösen használja.
     *
     * Az (string) cast hívási oldalon kell: ha a country_code hiányzik (pl.
     * valaki a country-selectoros redirect kihagyásával küldi az űrlapot),
     * a null a getCheckboxRulesForValidation() natív string paramétere miatt
     * TypeError-t (500) adna a szándékolt "country_code kötelező" validációs
     * hiba helyett.
     *
     * @return array<string, mixed>
     */
    public function passwordRegistrationRules(string $countryCode): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail, new EmailNotBlocklisted],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'country_code' => ['required', 'string', 'exists:legal_countries,code', $this->legalCompliance->countryCoverageRule()],
            ...$this->legalCompliance->getCheckboxRulesForValidation($countryCode),
        ];
    }

    /**
     * A foglalt e-mail-cím hibaüzenete: ha a belépő link be van kapcsolva, arra is utal.
     */
    public static function emailTakenMessage(): string
    {
        return __(LoginMethods::isEnabled('email_link') ? 'auth.email_taken_with_login_link' : 'auth.email_taken');
    }

    /**
     * Jelszavas regisztráció. A user és a jogi elfogadások naplója egy
     * tranzakcióban jön létre: ha a naplózás (DynamoDB vagy MySQL, lásd
     * LegalAcceptanceRepository) elhasal, nem marad félig létrejött, elfogadási
     * napló nélküli fiók. Egy már beírt DynamoDB-bejegyzést a visszagörgetés
     * nem töröl, az nem létező userre mutat.
     *
     * A becenevet az onboarding első lépése kéri be - addig a users.name NOT
     * NULL oszlop miatt az e-mail-cím helyi része áll helyette. A Profile sor
     * (nem, születési dátum) is az onboardingon jön létre.
     *
     * @param  array<string, mixed>  $data  a validált űrlap (email, password, country_code, jogi checkboxok)
     */
    public function registerWithPassword(array $data): User
    {
        $countryCode = $data['country_code'];
        $regionCode = LegalCountry::getRegionsForCountries()[$countryCode];

        // A tényleges elfogadott verziót MINDIG a publikált dokumentumból,
        // NEM a $data['privacy_policy']/['terms'] mezőkből olvassuk - azok
        // csak 'checkboxes' módban léteznek (lásd config('legal-compliance.
        // acceptance_mode')), a másik két módban a beküldés maga az elfogadás.
        $published = $this->legalCompliance->getPublishedDocuments($countryCode);

        try {
            return DB::transaction(function () use ($data, $countryCode, $regionCode, $published): User {
                $user = User::create([
                    'name' => Str::limit(Str::before($data['email'], '@'), 255, ''),
                    'email' => $data['email'],
                    'password' => Hash::make($data['password']),
                    'locale' => app()->getLocale(),
                    'default_region_code' => $regionCode,
                    'default_country_code' => $countryCode,
                    'temp_region_code' => $regionCode,
                    'accepted_compliance' => $this->complianceFields($published, $regionCode, $data),
                ]);

                $this->logAcceptances($user, $published, $countryCode, $regionCode, $data);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Párhuzamos regisztráció ugyanazzal a címmel: a validáció még szabadnak
            // látta, az egyediségi kényszer a második beszúrást utasítja el.
            throw ValidationException::withMessages(['email' => self::emailTakenMessage()]);
        }
    }

    /**
     * Jelszó nélküli regisztráció (social, SMS). A user, a profil, a jogi
     * elfogadások naplója és a hívó saját, a regisztrációhoz tartozó írásai
     * ($completeRegistration: pl. a social kötés, a telefonszám visszaélés-jele)
     * egy tranzakcióban jönnek létre: ha bármelyik lépés elhasal, nem marad
     * félig létrejött fiók.
     *
     * @param  array<string, mixed>  $data  a validált űrlap (name, birthdate, gender, country_code, jogi checkboxok)
     * @param  string|null  $verifiedPhone  a már megerősített telefonszám (telefonos regisztráció)
     * @param  (Closure(User): void)|null  $completeRegistration  a hívó saját írásai, ugyanabban a tranzakcióban
     */
    public function registerPasswordless(array $data, string $email, bool $emailVerified, ?string $verifiedPhone = null, ?Closure $completeRegistration = null): User
    {
        $countryCode = $data['country_code'];
        $regionCode = LegalCountry::getRegionsForCountries()[$countryCode];
        $published = $this->legalCompliance->getPublishedDocuments($countryCode);

        $newUserData = [
            'name' => $data['name'],
            'email' => $email,
            'password' => null,
            'locale' => app()->getLocale(),
            'default_region_code' => $regionCode,
            'default_country_code' => $countryCode,
            'temp_region_code' => $regionCode,
            'accepted_compliance' => $this->complianceFields($published, $regionCode, $data),
        ];

        if ($emailVerified) {
            $newUserData['email_verified_at'] = now();
        }

        return DB::transaction(function () use ($newUserData, $verifiedPhone, $data, $published, $countryCode, $regionCode, $completeRegistration): User {
            // A megerősített telefonszám már a létrehozó INSERT-be kerül - korábban
            // egy külön mentés volt, saját audit-jobbal és cache-törlésekkel.
            $user = new User($newUserData);
            if ($verifiedPhone !== null) {
                $user->setVerifiedPhone($verifiedPhone);
            }
            $user->save();

            // A nem és a születési dátum azonnal a Profile-ba kerül.
            Profile::create([
                'user_id' => $user->id,
                'gender' => $data['gender'],
                'birthdate' => $data['birthdate'],
            ]);

            $this->logAcceptances($user, $published, $countryCode, $regionCode, $data);

            if ($completeRegistration !== null) {
                $completeRegistration($user);
            }

            return $user;
        });
    }

    /**
     * A regisztráció közbeni egyedi-kulcs ütközés (versenyhelyzet: az előzetes ellenőrzés és
     * az INSERT között ugyanazt a címet / telefonszámot / social azonosítót más lefoglalta)
     * ValidationException-né alakítva - a webes hívók ezt használják; az API hívói a
     * UniqueConstraintViolationException-t maguk kezelik.
     *
     * Az ütköző kulcs alapján választ üzenetet: telefonszám, social azonosító, egyébként
     * (users.email) a foglalt e-mail-cím.
     */
    public static function validationExceptionForUniqueViolation(UniqueConstraintViolationException $e): ValidationException
    {
        $message = $e->getMessage();

        if (str_contains($message, 'phone')) {
            return ValidationException::withMessages(['email' => __('auth.phone_login.phone_taken')]);
        }

        if (str_contains($message, 'social_accounts') || str_contains($message, 'provider')) {
            return ValidationException::withMessages(['email' => __('auth.social.login_failed')]);
        }

        return ValidationException::withMessages(['email' => self::emailTakenMessage()]);
    }

    /**
     * @param  array<string, mixed>  $published  a publikált jogi dokumentumok (LegalComplianceService::getPublishedDocuments())
     * @param  array<string, mixed>  $data
     */
    private function logAcceptances(User $user, array $published, string $countryCode, string $regionCode, array $data): void
    {
        if (isset($published['privacy_policy'])) {
            $this->legalCompliance->logAcceptance($user->id, 'privacy_policy', $published['privacy_policy']['version'], $countryCode, null, $regionCode, $published['privacy_policy']['id'] ?? null);
        }
        if (isset($published['terms'][$regionCode])) {
            $this->legalCompliance->logAcceptance(
                $user->id,
                'terms',
                $published['terms'][$regionCode]['version'],
                $countryCode,
                $published['terms'][$regionCode]['legal_region_id'] ?? null,
                $regionCode,
                $published['terms'][$regionCode]['id'] ?? null,
            );
        }
        if (isset($data['marketing_consent'], $published['marketing_consent'])) {
            $this->legalCompliance->logAcceptance($user->id, 'marketing_consent', $published['marketing_consent']['version'], $countryCode, null, $regionCode, $published['marketing_consent']['id'] ?? null);
        }
    }

    /**
     * @param  array<string, mixed>  $published
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function complianceFields(array $published, string $regionCode, array $data): array
    {
        $userCompliance = [];

        if (isset($published['privacy_policy'])) {
            $userCompliance['privacy_policy'] = $published['privacy_policy']['version'];
        }
        if (isset($published['terms'][$regionCode])) {
            $userCompliance['terms'] = [$regionCode => $published['terms'][$regionCode]['version']];
        }
        if (isset($data['marketing_consent'], $published['marketing_consent'])) {
            $userCompliance['marketing_consent'] = $published['marketing_consent']['version'];
        }

        return $userCompliance;
    }
}
