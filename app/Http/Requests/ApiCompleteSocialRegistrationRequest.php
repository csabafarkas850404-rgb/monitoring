<?php

namespace App\Http\Requests;

use App\DTOs\SocialIdentity;
use App\Exceptions\SocialLoginException;
use App\Services\Social\PendingSocialRegistrationStore;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A közösségi regisztráció befejezése a mobil API-n (POST /api/v1/auth/social/
 * complete): a webes /register/social/complete mezői (CompleteSocialRegistration
 * Request), plusz a függő regisztrációt azonosító registration_token. Az
 * e-mail-címet csak akkor kérjük, ha a provider nem adott.
 *
 * A lejárt vagy ismeretlen tokent a controller 410-es hibával zárja
 * (registration_expired) - ez a validáció előtt dől el, mert a szabályok a
 * függő regisztráción múlnak.
 */
class ApiCompleteSocialRegistrationRequest extends FormRequest
{
    private ?SocialIdentity $pending = null;

    /**
     * Lejárt vagy ismeretlen tokennél nincs mit validálni: 410. (A hiányzó
     * vagy rossz alakú tokent a validáció jelzi.)
     */
    public function authorize(): bool
    {
        $token = $this->input('registration_token');

        if (is_string($token) && strlen($token) === 64 && $this->pendingIdentity() === null) {
            throw SocialLoginException::registrationExpired();
        }

        return true;
    }

    /**
     * A függő regisztráció identitása (egy kérésben egyszer olvassuk a cache-t).
     */
    public function pendingIdentity(): ?SocialIdentity
    {
        $token = $this->input('registration_token');

        if (! is_string($token)) {
            return null;
        }

        return $this->pending ??= app(PendingSocialRegistrationStore::class)->get($token);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_token' => ['required', 'string', 'size:64'],
            ...CompleteSocialRegistrationRequest::rulesFor(filled($this->pendingIdentity()?->email), $this->input('country_code')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.unique' => __('auth.social.email_exists')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => mb_strtolower(__('profile.name_label'))];
    }
}
