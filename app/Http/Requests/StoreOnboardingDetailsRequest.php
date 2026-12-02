<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Rules\AdultBirthdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Az onboarding első lépése (OnboardingController::storeDetails()): becenév,
 * születési dátum és nem.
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
            'gender' => ['required', Rule::enum(Gender::class)],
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
