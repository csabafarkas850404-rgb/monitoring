<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Models\Profile;
use App\Rules\AdultBirthdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A profil mentése (ProfileController::update()): becenév, nem és - ha még
 * nincs - születési dátum.
 *
 * A nem - a születési dátumhoz hasonlóan - csak egyszer, az onboarding
 * során állítható be: ha már meg van adva, a UI-on nem is szerkeszthető,
 * ezért a validáció csak addig kéri kötelezően, amíg nincs kitöltve. A
 * születési dátum, ha a regisztrációkor a session-be került (lásd
 * Profile::SESSION_BIRTHDATE_KEY), nem kérendő újra.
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
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'gender' => [$this->genderAlreadySet() ? 'sometimes' : 'required', Rule::enum(Gender::class)],
        ];

        if ($this->birthdateMissing()) {
            $rules['birthdate'] = ['required', 'date', new AdultBirthdate($this->user()->default_country_code)];
        }

        return $rules;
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

    public function genderAlreadySet(): bool
    {
        return $this->profile()->gender !== null;
    }

    public function birthdateMissing(): bool
    {
        return $this->profile()->birthdate === null && ! $this->session()->has(Profile::SESSION_BIRTHDATE_KEY);
    }
}
