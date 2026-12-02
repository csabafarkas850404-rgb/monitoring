<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

/**
 * Jelszócsere / első jelszó beállítása (AccountController::updatePassword()).
 */
class UpdateAccountPasswordRequest extends CurrentPasswordConfirmedRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => $this->currentPasswordRules(),
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
