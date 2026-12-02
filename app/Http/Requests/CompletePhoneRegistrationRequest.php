<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Http\Controllers\Auth\PhoneLoginController;
use App\Rules\AdultBirthdate;
use App\Rules\EmailNotBlocklisted;
use App\Rules\NotDisposableEmail;
use App\Services\LegalComplianceService;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * A telefonszámos regisztráció befejezése (PhoneLoginController::completeRegistration()).
 */
class CompletePhoneRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        return $this->session()->has(PhoneLoginController::SESSION_PENDING_KEY);
    }

    /**
     * Függő regisztráció nélkül (pl. lejárt a session) nincs mit befejezni:
     * a validáció előtt a telefonos belépő oldalra irányítunk.
     */
    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(redirect()->route('login.phone'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::rulesFor($this->input('country_code'));
    }

    /**
     * A befejező űrlap szabályai - a mobil API (ApiCompletePhoneRegistrationRequest)
     * is ezt használja.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(mixed $countryCode): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail, new EmailNotBlocklisted],
            'birthdate' => ['required', 'date', new AdultBirthdate(is_string($countryCode) ? $countryCode : null)],
            'gender' => ['required', Rule::enum(Gender::class)],
            'country_code' => ['required', 'string', 'exists:legal_countries,code', app(LegalComplianceService::class)->countryCoverageRule()],
        ], app(LegalComplianceService::class)->getCheckboxRulesForValidation((string) $countryCode));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => __('auth.phone_login.email_exists'),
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
