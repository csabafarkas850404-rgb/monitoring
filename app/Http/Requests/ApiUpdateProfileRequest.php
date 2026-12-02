<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Models\Profile;
use App\Rules\AdultBirthdate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A profil módosítása a mobil API-n (PATCH /api/v1/profile): becenév, és - amíg
 * még nincs megadva - a nem és a születési dátum. Részleges módosítás: csak a
 * küldött mezők számítanak. A webes UpdateProfileRequest-től eltérően nincs
 * session (a regisztrációkor bekért dátum nem várakozik benne), és az egyszer
 * megadott nem / születési dátum megváltoztatási kísérlete hibát ad a
 * csendes figyelmen kívül hagyás helyett (az app lássa, hogy nem módosítható);
 * az azonos érték elfogadott.
 */
class ApiUpdateProfileRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'gender' => ['sometimes', 'required', Rule::enum(Gender::class)],
            'birthdate' => ['sometimes', 'required', 'date', new AdultBirthdate($this->user()->default_country_code)],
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

    /**
     * A már megadott nem és születési dátum nem módosítható.
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $profile = $this->profile();

            if ($profile->gender !== null && $this->filled('gender') && $this->input('gender') !== $profile->gender->value) {
                $validator->errors()->add('gender', __('api-features.gender_locked'));
            }

            if ($profile->birthdate !== null && $this->filled('birthdate') && $this->date('birthdate')?->toDateString() !== $profile->birthdate->toDateString()) {
                $validator->errors()->add('birthdate', __('api-features.birthdate_locked'));
            }
        }];
    }
}
