<?php

namespace App\Http\Requests;

use App\Services\UserRegistrationService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Jelszavas regisztráció a mobil API-n (POST /api/v1/auth/register): a webes
 * űrlap mezői és szabályai (UserRegistrationService::passwordRegistrationRules()),
 * Turnstile és honeypot nélkül.
 */
class ApiRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return app(UserRegistrationService::class)->passwordRegistrationRules(is_string($this->input('country_code')) ? $this->input('country_code') : '');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.unique' => UserRegistrationService::emailTakenMessage()];
    }
}
