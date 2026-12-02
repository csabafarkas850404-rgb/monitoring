<?php

namespace App\Http\Requests;

use App\Services\PhoneChallengeStore;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A levélbeli belépő link felhasználása a mobil API-n (POST /api/v1/auth/link/
 * consume): a linkben lévő 64 karakteres token (a link a 2. fázis universal
 * linkjével nyílik meg az appban), és - ha van - a challenge_id, amivel az
 * app a belépést indította (a telefonos belépés e-mailes megerősítésénél a
 * phone/verify challenge_id-je). Challenge_id nélkül a link másik eszközön
 * nyílt meg: beléptet, de a szám igazolását nem frissíti.
 */
class ApiConsumeLoginLinkRequest extends FormRequest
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
        return [
            'token' => ['required', 'string', 'alpha_num:ascii', 'size:64'],
            'challenge_id' => ['nullable', 'string', 'alpha_num:ascii', 'size:'.PhoneChallengeStore::ID_LENGTH],
        ];
    }
}
