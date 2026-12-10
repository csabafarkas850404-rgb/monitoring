<?php

namespace App\Http\Requests;

use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A profil mentése (ProfileController::update()): a név és a havi riport e-mail kapcsolója. A webes felület nem kér
 * születési dátumot (a jogi elfogadás elég); ha a regisztrációkor a session-be került (lásd
 * Profile::SESSION_BIRTHDATE_KEY), a mentés azt is beírja.
 */
class UpdateProfileRequest extends FormRequest
{
    private ?Profile $profile = null;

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
            'name' => ['required', 'string', 'max:255'],
            'monthly_report_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => mb_strtolower(__('profile.name_label'))];
    }

    /**
     * A user profilja (vagy egy még nem mentett, üres) - kérésenként egyszer
     * töltjük be, a controller is ezt használja.
     */
    public function profile(): Profile
    {
        return $this->profile ??= $this->user()->profile()->firstOrNew();
    }
}
