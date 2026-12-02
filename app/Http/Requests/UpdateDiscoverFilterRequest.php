<?php

namespace App\Http\Requests;

use App\Enums\LookingFor;
use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A Felfedezés szűrőjének mentése (DiscoverController::updateFilter()).
 */
class UpdateDiscoverFilterRequest extends FormRequest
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
            'looking_for' => ['required', Rule::enum(LookingFor::class)],
            'age_min' => ['required', 'integer', 'between:'.Profile::FILTER_AGE_MIN.','.Profile::FILTER_AGE_MAX],
            'age_max' => ['required', 'integer', 'between:'.Profile::FILTER_AGE_MIN.','.Profile::FILTER_AGE_MAX, 'gte:age_min'],
            'distance_max' => ['required', 'integer', 'between:1,'.Profile::filterDistanceMax()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'looking_for' => mb_strtolower(__('profile.looking_for_label')),
            'age_min' => __('discover.filter_attribute_age_min'),
            'age_max' => __('discover.filter_attribute_age_max'),
            'distance_max' => __('discover.filter_attribute_distance_max'),
        ];
    }
}
