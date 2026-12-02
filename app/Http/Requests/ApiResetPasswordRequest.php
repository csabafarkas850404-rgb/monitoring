<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rules\Password;

/**
 * Jelszó-visszaállítás a mobil API-n (POST /api/v1/auth/password/reset): a
 * levélbeli link tokenje, az e-mail-cím és az új jelszó.
 *
 * A link (lásd ResetPasswordQueued) a címet titkosítva hordozza
 * (encrypted_email), amit az app nem tud kibontani - ezért az email helyett
 * az encrypted_email is küldhető, a szerver bontja ki. A kettő közül
 * pontosan az egyik szükséges.
 */
class ApiResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (filled($this->input('email')) || ! is_string($this->input('encrypted_email'))) {
            return;
        }

        try {
            $this->merge(['email' => Crypt::decryptString($this->input('encrypted_email'))]);
        } catch (DecryptException) {
            // Hibás vagy régi (APP_KEY-csere előtti) link: az email hiányzó marad, a validáció jelzi.
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'encrypted_email' => ['nullable', 'string', 'max:1024'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
