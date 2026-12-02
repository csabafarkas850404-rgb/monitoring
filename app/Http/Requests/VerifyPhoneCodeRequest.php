<?php

namespace App\Http\Requests;

use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A telefonra küldött SMS-kód ellenőrzése - az SMS-es belépés
 * (PhoneLoginController::verify()) és a fiókhoz adandó szám igazolása
 * (AccountPhoneController::verify()) is ezt használja.
 */
class VerifyPhoneCodeRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:10'],
        ];
    }
}
