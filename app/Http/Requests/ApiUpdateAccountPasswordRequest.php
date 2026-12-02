<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Jelszócsere a mobil API-n (PATCH /api/v1/account/password). A webes
 * UpdateAccountPasswordRequest szabályai a jelszóra; a jelenlegi jelszót nem
 * kérjük újra, mert az újra-azonosítást az api.confirmed adja.
 */
class ApiUpdateAccountPasswordRequest extends FormRequest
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
            'password' => ['required', 'string', Password::defaults()],
        ];
    }
}
