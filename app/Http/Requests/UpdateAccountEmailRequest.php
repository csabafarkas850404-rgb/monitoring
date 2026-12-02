<?php

namespace App\Http\Requests;

use App\Rules\EmailNotBlocklisted;
use App\Rules\NotDisposableEmail;

/**
 * E-mail-cím cseréjének kérése (AccountController::updateEmail()).
 */
class UpdateAccountEmailRequest extends CurrentPasswordConfirmedRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', 'confirmed', 'unique:users,email', new NotDisposableEmail, new EmailNotBlocklisted],
            'current_password' => $this->currentPasswordRules(),
        ];
    }
}
