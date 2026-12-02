<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApiLogoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * all_devices: az összes bejelentkezés refresh tokenjét visszavonja,
     * nem csak ezét (a token "sid" claimje szerintit), és a user összes
     * iOS/Android push-tokenjét törli.
     *
     * push_token: (opcionális) az ezen az eszközön regisztrált FCM-token,
     * amit a kijelentkezés töröl - különben a kijelentkezett eszközre a
     * következő bejelentkezésig érkeznének az értesítések.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'all_devices' => ['sometimes', 'boolean'],
            'push_token' => ['sometimes', 'nullable', 'string', 'max:512'],
        ];
    }
}
