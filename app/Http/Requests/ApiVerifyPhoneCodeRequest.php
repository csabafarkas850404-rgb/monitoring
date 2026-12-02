<?php

namespace App\Http\Requests;

use App\Services\PhoneChallengeStore;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A telefonra küldött SMS-kód ellenőrzése a mobil API-n (POST /api/v1/auth/phone/
 * verify, /account/phone/verify): a challenge_id köti a kódot a kérőhöz.
 */
class ApiVerifyPhoneCodeRequest extends FormRequest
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
            'challenge_id' => ['required', 'string', 'alpha_num:ascii', 'size:'.PhoneChallengeStore::ID_LENGTH],
            'code' => ['required', 'string', 'max:10'],
        ];
    }
}
