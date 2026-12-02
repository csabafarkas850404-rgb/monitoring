<?php

namespace App\Http\Requests;

use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Belépő link kérése e-mailben a mobil API-n (POST /api/v1/auth/link/send).
 * A válasz akkor is egyforma, ha nincs ilyen fiók.
 */
class ApiSendLoginLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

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
