<?php

namespace App\Http\Requests;

use App\Rules\EmailNotBlocklisted;
use App\Rules\NotDisposableEmail;
use Illuminate\Foundation\Http\FormRequest;

/**
 * E-mail-csere kérése a mobil API-n (PATCH /api/v1/account/email). A webes
 * UpdateAccountEmailRequest-tel azonos címszabályok; a jelenlegi jelszót és az
 * "email megerősítése" mezőt nem kérjük: az újra-azonosítást az api.confirmed
 * (confirmation_token) adja, a cím begépelését az app maga ellenőrzi.
 */
class ApiUpdateAccountEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', 'unique:users,email', new NotDisposableEmail, new EmailNotBlocklisted],
        ];
    }
}
