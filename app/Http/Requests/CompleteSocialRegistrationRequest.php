<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Rules\AdultBirthdate;
use App\Rules\EmailNotBlocklisted;
use App\Rules\NotDisposableEmail;
use App\Services\LegalComplianceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

/**
 * A közösségi fiókos (Google/Facebook) regisztráció befejezése
 * (SocialLoginController::completeRegistration()). Az e-mail-címet csak
 * akkor kérjük, ha a provider nem adott (lásd a függő regisztrációt a
 * sessionben).
 */
class CompleteSocialRegistrationRequest extends FormRequest
{
    /**
     * Függő regisztráció nélkül (pl. lejárt a session) nincs mit befejezni:
     * a validáció előtt a regisztrációs oldalra irányítunk.
     */
    public function authorize(): bool
    {
        return Session::has(SocialLoginController::SESSION_KEY);
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(redirect()->route('register'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pending = Session::get(SocialLoginController::SESSION_KEY);

        return self::rulesFor(filled($pending['email'] ?? null), $this->input('country_code'));
    }

    /**
     * A befejező űrlap szabályai - a mobil API (ApiCompleteSocialRegistrationRequest)
     * is ezt használja.
     *
     * @param  bool  $providerGaveEmail  a provider adott-e e-mail-címet (ha nem, a usernek kell megadnia)
     * @return array<string, mixed>
     */
    public static function rulesFor(bool $providerGaveEmail, mixed $countryCode): array
    {
        $countryCode = is_string($countryCode) ? $countryCode : null;

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'birthdate' => ['required', 'date', new AdultBirthdate($countryCode)],
            'gender' => ['required', Rule::enum(Gender::class)],
            'country_code' => ['required', 'string', 'exists:legal_countries,code', app(LegalComplianceService::class)->countryCoverageRule()],
        ];

        if (! $providerGaveEmail) {
            $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail, new EmailNotBlocklisted];
        }

        return array_merge($rules, app(LegalComplianceService::class)->getCheckboxRulesForValidation((string) $countryCode));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('auth.social.email_exists'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => mb_strtolower(__('profile.name_label'))];
    }
}
