<?php

namespace App\Http\Requests;

use App\Services\IdentityConfirmationCodeService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Megerősítés kényes művelethez (POST /api/v1/auth/confirm): jelszavas usernél
 * a jelszó, jelszó nélkülinél az e-mailben kapott kód - a másik mezőt
 * figyelmen kívül hagyja, így egy e-mail-kód a jelszót nem tudja kiváltani
 * (mint a webes ConfirmPasswordController).
 */
class ApiConfirmRequest extends FormRequest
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
        // A 'bail' a 'string' után: egy tömbként beküldött jelszó ne okozzon 500-at.
        return app(IdentityConfirmationCodeService::class)->isAvailableFor($this->user())
            ? ['code' => ['bail', 'required', 'string', 'max:20']]
            : ['password' => ['bail', 'required', 'string', 'max:255']];
    }
}
