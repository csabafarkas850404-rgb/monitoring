<?php

namespace App\Http\Requests;

use App\Rules\Turnstile;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Az SMS-kód újraküldése a sessionben lévő számra
 * (PhoneLoginController::resend()). Minden kiküldött SMS egy
 * captcha-megoldásba kerül.
 */
class ResendPhoneLoginCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cf-turnstile-response' => [new Turnstile],
        ];
    }
}
