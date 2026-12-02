<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Az e-mail-csere megerősítése a mobil API-n (POST /api/v1/account/email/confirm):
 * a megerősítő levél aláírt linkjének paraméterei (id, hash, expires, signature).
 */
class ApiConfirmEmailChangeRequest extends FormRequest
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
            'id' => ['required', 'integer', 'min:1', 'max:999999999999999999'],
            'hash' => ['required', 'string', 'size:40'],
            'expires' => ['required', 'integer'],
            'signature' => ['required', 'string', 'max:128'],
        ];
    }
}
