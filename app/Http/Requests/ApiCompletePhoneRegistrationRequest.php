<?php

namespace App\Http\Requests;

use App\Exceptions\ApiAuthException;
use App\Services\PendingPhoneRegistrationStore;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A telefonszámos regisztráció befejezése a mobil API-n (POST /api/v1/auth/phone/
 * complete): a webes /register/phone/complete mezői (CompletePhoneRegistrationRequest),
 * plusz a függő regisztrációt azonosító registration_token.
 *
 * A lejárt vagy ismeretlen tokent 410-es hibával zárja (registration_expired) -
 * ez a validáció előtt dől el, mert a szabályok a függő regisztráción múlnak.
 */
class ApiCompletePhoneRegistrationRequest extends FormRequest
{
    private ?string $pendingPhone = null;

    public function authorize(): bool
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        $token = $this->input('registration_token');

        if (is_string($token) && strlen($token) === PendingPhoneRegistrationStore::TOKEN_LENGTH && $this->pendingPhone() === null) {
            throw ApiAuthException::registrationExpired();
        }

        return true;
    }

    /**
     * A függő regisztráció igazolt száma (egy kérésben egyszer olvassuk a cache-t).
     */
    public function pendingPhone(): ?string
    {
        $token = $this->input('registration_token');

        if (! is_string($token)) {
            return null;
        }

        return $this->pendingPhone ??= app(PendingPhoneRegistrationStore::class)->get($token);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_token' => ['required', 'string', 'size:'.PendingPhoneRegistrationStore::TOKEN_LENGTH],
            ...CompletePhoneRegistrationRequest::rulesFor($this->input('country_code')),
        ];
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
