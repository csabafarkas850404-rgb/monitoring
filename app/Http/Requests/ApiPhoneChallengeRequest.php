<?php

namespace App\Http\Requests;

use App\Services\PhoneChallengeStore;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Egy meglévő SMS-kódos művelet (challenge_id) hivatkozása: az SMS-kód
 * újraküldése (POST /api/v1/auth/phone/resend, /account/phone/resend).
 */
class ApiPhoneChallengeRequest extends FormRequest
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
        ];
    }
}
