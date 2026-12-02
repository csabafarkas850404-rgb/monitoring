<?php

namespace App\Http\Requests;

use App\Rules\AdultBirthdate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Az onboarding lépése (OnboardingController::storeDetails()): becenév és
 * születési dátum.
 */
class StoreOnboardingDetailsRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'birthdate' => ['required', 'date', new AdultBirthdate($this->user()->default_country_code)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => mb_strtolower(__('profile.name_label'))];
    }
}
