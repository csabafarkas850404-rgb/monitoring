<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Az e-mail aktiválása a mobil API-n (POST /api/v1/auth/email/verify): az
 * aktiváló levél aláírt linkjének paraméterei (id, hash, expires, signature -
 * a link a 2. fázis universal linkjével nyílik meg az appban).
 *
 * A jelszó: a webes link csak a fiókkal belépett sessionben aktivál (lásd
 * VerificationController::verify()), hogy a fiókot az aktiválja, aki a
 * regisztrációkor használt belépési módot ÉS a postafiókot is birtokolja. Az
 * API-n aktiválatlan user nem léphet be, ezért a jelszavas fióknál a jelszó
 * bizonyítja az első felet. Jelszó nélküli fióknál (social, SMS) nincs mit
 * küldeni: ott az aktiválás átvétel (UnverifiedAccountClaimService), kivéve ha
 * a kérés a regisztráló eszközéről jön: az a regisztráció válaszában kapott
 * activation_token-t küldi (EmailActivationBindingStore).
 */
class ApiVerifyEmailRequest extends FormRequest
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
            'password' => ['nullable', 'string', 'max:255'],
            'activation_token' => ['nullable', 'string', 'size:64'],
        ];
    }
}
