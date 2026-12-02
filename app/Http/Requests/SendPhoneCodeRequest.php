<?php

namespace App\Http\Requests;

use App\Rules\Turnstile;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * SMS-kód kérése egy telefonszámra - az SMS-es belépés
 * (PhoneLoginController::send()) és a fiókhoz adandó szám igazolása
 * (AccountPhoneController::send()) is ezt használja.
 */
class SendPhoneCodeRequest extends FormRequest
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
            'phone' => ['required', 'string', 'max:30'],
            'cf-turnstile-response' => [new Turnstile],
        ];
    }
}
