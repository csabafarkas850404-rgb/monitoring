<?php

namespace App\Http\Requests;

use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * SMS-kód kérése egy telefonszámra a mobil API-n: az SMS-es belépés
 * (POST /api/v1/auth/phone/send) és a fiókhoz adandó szám igazolása
 * (POST /api/v1/account/phone) is ezt használja. Captcha nincs (az API-n nincs
 * Turnstile): az IP-nkénti throttle és a telefonszámonkénti napi limitek védenek.
 *
 * A 'country_code' (ISO 3166-1 alpha-2) a nemzeti formátumú szám (pl. 06 30 ...)
 * értelmezéséhez kell; nélküle a kérés országa (és az engedélyezett országok) számít.
 */
class ApiSendPhoneCodeRequest extends FormRequest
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
            'country_code' => ['nullable', 'string', 'alpha:ascii', 'size:2'],
        ];
    }
}
