<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Egyetlen e-mail-cím mezős API-kérés: az aktiváló levél újraküldése
 * (POST /api/v1/auth/email/resend) és az elfelejtett jelszó (POST /api/v1/
 * auth/password/forgot). A válasz mindkettőnél egyforma, akár létezik a fiók,
 * akár nem.
 */
class ApiEmailRequest extends FormRequest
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
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }
}
