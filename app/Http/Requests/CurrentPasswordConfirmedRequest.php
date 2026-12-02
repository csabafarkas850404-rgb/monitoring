<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Közös alap az érzékeny fiókműveletekhez, amelyek a jelenlegi jelszót is
 * kérik (e-mail- és jelszócsere).
 */
abstract class CurrentPasswordConfirmedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Jelszó nélküli fióknál (social, belépő link, telefon) nincs jelenlegi
     * jelszó, amit meg lehetne adni - ott a password.confirm middleware
     * emailben küldött kóddal azonosít újra (lásd App\Http\Controllers\
     * Auth\ConfirmPasswordController).
     *
     * @return list<string>
     */
    protected function currentPasswordRules(): array
    {
        return $this->user()->password === null ? [] : ['bail', 'required', 'string', 'current_password'];
    }
}
