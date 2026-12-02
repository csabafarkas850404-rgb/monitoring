<?php

namespace App\Http\Requests;

use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A mobilapp natív közösségi belépése (POST /api/v1/auth/social/{provider}).
 * A mezők providerenként mások, mert a natív SDK-k más tokent adnak:
 *
 * - google: id_token (ID token);
 * - facebook: access_token;
 * - apple: identity_token + nonce + authorization_code, és az első belépéskor
 *   a név, amit az Apple csak a kliensnek ad át.
 */
class SocialLoginRequest extends FormRequest
{
    /**
     * Kikapcsolt vagy ismeretlen providerre 404 (a validáció előtt), mint a
     * webes /login/{provider}: amíg nincs beállítva, a végpont nem létezik.
     */
    public function authorize(): bool
    {
        abort_unless(
            in_array($this->route('provider'), LoginMethods::SOCIAL_PROVIDERS, true) && LoginMethods::isEnabledForApp($this->route('provider')),
            404,
        );

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match ($this->route('provider')) {
            'google' => ['id_token' => ['required', 'string', 'max:4096']],
            'facebook' => ['access_token' => ['required', 'string', 'max:2048']],
            'apple' => [
                'identity_token' => ['required', 'string', 'max:4096'],
                'nonce' => ['required', 'string', 'max:256'],
                'authorization_code' => ['required', 'string', 'max:1024'],
                'name' => ['nullable', 'string', 'max:255'],
            ],
            default => [],
        };
    }
}
